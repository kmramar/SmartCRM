<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Team;
use App\Models\User;
use App\Services\DefaultPipelineProvisioner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class ActivityCrudTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_index_returns_tenant_scoped_activities_with_page_mode(): void
    {
        $workspace = $this->createWorkspace();
        $activity = $this->createActivity($workspace);
        $foreign = $this->createWorkspace(authenticate: false);
        $this->createActivity($foreign);

        $this->get(route('activities.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Activities/Index')
                ->where('pageMode', 'activities')
                ->has('records.data', 1)
                ->where('records.data.0.id', $activity->id)
                ->where('records.data.0.recordKind', 'activity')
                ->where('records.data.0.type', 'Call')
                ->where('records.data.0.status', 'Scheduled')
                ->where('counts.activities', 1)
                ->has('owners', 1));
    }

    public function test_store_creates_scheduled_activity_with_independent_associations(): void
    {
        $workspace = $this->createWorkspace();
        $otherCompany = Company::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Other '.Str::uuid(),
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            'status' => 'active',
        ]);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'company_id' => $otherCompany->id,
        ]))->assertRedirect(route('activities.index'))->assertSessionHasNoErrors();

        $activity = Activity::query()->firstOrFail();
        $this->assertSame($workspace['organization']->id, $activity->organization_id);
        $this->assertSame($workspace['membership']->id, $activity->created_by_membership_id);
        $this->assertSame($workspace['membership']->id, $activity->owner_membership_id);
        $this->assertSame($workspace['contact']->id, $activity->contact_id);
        $this->assertSame($otherCompany->id, $activity->company_id);
        $this->assertSame($workspace['deal']->id, $activity->deal_id);
        $this->assertSame('scheduled', $activity->status);
        $this->assertNotNull($activity->scheduled_at);
        $this->assertNull($activity->occurred_at);
        $this->assertNull($activity->cancelled_at);
    }

    public function test_store_completed_activity_sets_occurred_at_and_scheduled_date_is_optional(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'status' => 'completed',
            'scheduled_date' => null,
            'scheduled_time' => null,
            'duration_minutes' => 45,
            'outcome' => 'Left a voicemail',
        ]))->assertRedirect(route('activities.index'))->assertSessionHasNoErrors();

        $activity = Activity::query()->firstOrFail();
        $this->assertSame('completed', $activity->status);
        $this->assertNull($activity->scheduled_at);
        $this->assertNotNull($activity->occurred_at);
        $this->assertNull($activity->cancelled_at);
        $this->assertSame(45, $activity->duration_minutes);
        $this->assertSame('Left a voicemail', $activity->outcome);
    }

    public function test_store_cancelled_activity_sets_cancelled_at(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'status' => 'cancelled',
        ]))->assertRedirect(route('activities.index'))->assertSessionHasNoErrors();

        $activity = Activity::query()->firstOrFail();
        $this->assertSame('cancelled', $activity->status);
        $this->assertNotNull($activity->scheduled_at);
        $this->assertNotNull($activity->cancelled_at);
        $this->assertNull($activity->occurred_at);
    }

    public function test_store_validation_rejects_invalid_and_cross_tenant_fields(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);
        $inactive = $this->createMembership($workspace['organization'], status: 'invited');
        $team = $this->createTeam($workspace, [$workspace['membership']->id]);
        $outsider = $this->createMembership($workspace['organization']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, ['title' => '']))
            ->assertSessionHasErrors(['title']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, ['type' => 'sms']))
            ->assertSessionHasErrors(['type']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'scheduled_date' => null,
            'scheduled_time' => null,
        ]))->assertSessionHasErrors(['scheduled_date', 'scheduled_time']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'status' => 'cancelled',
            'scheduled_date' => null,
            'scheduled_time' => null,
        ]))->assertSessionHasErrors(['scheduled_date', 'scheduled_time']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'owner_membership_id' => $foreign['membership']->id,
        ]))->assertSessionHasErrors(['owner_membership_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'owner_membership_id' => $inactive->id,
        ]))->assertSessionHasErrors(['owner_membership_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'team_id' => $foreign['team']->id,
        ]))->assertSessionHasErrors(['team_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'team_id' => $team->id,
            'owner_membership_id' => $outsider->id,
        ]))->assertSessionHasErrors(['owner_membership_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'contact_id' => $foreign['contact']->id,
        ]))->assertSessionHasErrors(['contact_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'company_id' => $foreign['company']->id,
        ]))->assertSessionHasErrors(['company_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'deal_id' => $foreign['deal']->id,
        ]))->assertSessionHasErrors(['deal_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'organization_id' => $workspace['organization']->id,
        ]))->assertSessionHasErrors(['organization_id']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'occurred_at' => now()->toDateTimeString(),
        ]))->assertSessionHasErrors(['occurred_at']);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'duration_minutes' => -5,
        ]))->assertSessionHasErrors(['duration_minutes']);

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_store_accepts_team_when_owner_is_a_team_member(): void
    {
        $workspace = $this->createWorkspace();
        $team = $this->createTeam($workspace, [$workspace['membership']->id]);

        $this->post(route('activities.store'), $this->activityPayload($workspace, [
            'team_id' => $team->id,
        ]))->assertRedirect(route('activities.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('activities', ['team_id' => $team->id]);
    }

    public function test_show_returns_selected_activity_and_cross_tenant_show_is_404(): void
    {
        $workspace = $this->createWorkspace();
        $activity = $this->createActivity($workspace);
        $foreign = $this->createWorkspace(authenticate: false);
        $foreignActivity = $this->createActivity($foreign);

        $this->get(route('activities.show', $activity))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Activities/Index')
                ->where('selectedRecord.kind', 'activity')
                ->where('selectedRecord.mode', 'view')
                ->where('selectedRecord.record.id', $activity->id)
                ->where('selectedRecord.record.status', 'Scheduled'));

        $this->get(route('activities.show', ['activity' => $activity->id, 'intent' => 'edit']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedRecord.mode', 'edit'));

        $this->get(route('activities.show', $foreignActivity))->assertNotFound();
    }

    public function test_update_transitions_lifecycle_timestamps_server_side(): void
    {
        $workspace = $this->createWorkspace();
        $activity = $this->createActivity($workspace);

        $this->put(route('activities.update', $activity), $this->activityPayload($workspace, [
            'status' => 'completed',
            'title' => 'Completed call',
        ]))->assertRedirect(route('activities.index'))->assertSessionHasNoErrors();

        $activity->refresh();
        $this->assertSame('completed', $activity->status);
        $this->assertNotNull($activity->occurred_at);
        $this->assertNull($activity->cancelled_at);

        $this->put(route('activities.update', $activity), $this->activityPayload($workspace, [
            'status' => 'cancelled',
            'title' => 'Completed call',
        ]))->assertSessionHasNoErrors();

        $activity->refresh();
        $this->assertSame('cancelled', $activity->status);
        $this->assertNull($activity->occurred_at);
        $this->assertNotNull($activity->cancelled_at);

        $this->put(route('activities.update', $activity), $this->activityPayload($workspace, [
            'status' => 'scheduled',
            'title' => 'Completed call',
        ]))->assertSessionHasNoErrors();

        $activity->refresh();
        $this->assertSame('scheduled', $activity->status);
        $this->assertNotNull($activity->scheduled_at);
        $this->assertNull($activity->occurred_at);
        $this->assertNull($activity->cancelled_at);
    }

    public function test_update_and_destroy_reject_cross_tenant_activities(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);
        $foreignActivity = $this->createActivity($foreign);

        $this->put(route('activities.update', $foreignActivity), $this->activityPayload($workspace))
            ->assertNotFound();

        $this->delete(route('activities.destroy', $foreignActivity))->assertNotFound();

        $this->assertNotSoftDeleted('activities', ['id' => $foreignActivity->id]);
    }

    public function test_destroy_soft_deletes_activity(): void
    {
        $workspace = $this->createWorkspace();
        $activity = $this->createActivity($workspace);

        $this->delete(route('activities.destroy', $activity))
            ->assertRedirect(route('activities.index'));

        $this->assertSoftDeleted('activities', ['id' => $activity->id]);
    }

    public function test_index_calendar_records_include_tasks_and_scheduled_activities_only(): void
    {
        $workspace = $this->createWorkspace();
        $this->createActivity($workspace, ['title' => 'Scheduled call']);
        $this->createActivity($workspace, [
            'title' => 'Completed call',
            'status' => 'completed',
            'scheduled_at' => null,
            'occurred_at' => now(),
            'cancelled_at' => null,
        ]);

        $this->get(route('activities.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('calendarRecords', 1)
                ->where('calendarRecords.0.title', 'Scheduled call')
                ->where('calendarRecords.0.recordKind', 'activity'));
    }

    public function test_database_constraints_reject_invalid_type_lifecycle_and_cross_org_records(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);

        try {
            $this->createActivity($workspace, ['type' => 'sms']);
            $this->fail('Expected QueryException for invalid activity type.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->createActivity($workspace, [
                'status' => 'scheduled',
                'scheduled_at' => now()->addDay(),
                'occurred_at' => now(),
                'cancelled_at' => null,
            ]);
            $this->fail('Expected QueryException for scheduled activity with occurred_at.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->createActivity($workspace, ['contact_id' => $foreign['contact']->id]);
            $this->fail('Expected QueryException for cross-organization contact.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    private function createWorkspace(bool $authenticate = true): array
    {
        $user = User::factory()->create();
        $organization = $authenticate
            ? $this->authenticateWithActiveOrganization($user)
            : $this->createActiveOrganizationFor($user);
        $membership = $organization->memberships()->firstOrFail();
        $organization->settings()->create([
            'timezone' => 'UTC',
            'default_currency' => null,
        ]);
        $pipeline = app(DefaultPipelineProvisioner::class)->provision($organization, $membership);
        $company = Company::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Company '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
        $contact = Contact::query()->create([
            'organization_id' => $organization->id,
            'full_name' => 'Contact '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
        $contact->syncCompanyAssociations([[
            'company_id' => $company->id,
            'is_primary' => true,
        ]]);
        $deal = Deal::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Deal '.Str::uuid(),
            'pipeline_id' => $pipeline->id,
            'stage_id' => $pipeline->stages()->firstOrFail()->id,
            'company_id' => $company->id,
            'primary_contact_id' => $contact->id,
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'priority' => 'medium',
            'amount' => '1000.0000',
            'currency' => 'USD',
        ]);
        $team = $this->createTeam([
            'organization' => $organization,
            'membership' => $membership,
        ], []);

        return compact('user', 'organization', 'membership', 'company', 'contact', 'deal', 'team');
    }

    private function activityPayload(array $workspace, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Activity '.Str::uuid(),
            'type' => 'call',
            'description' => null,
            'status' => 'scheduled',
            'scheduled_date' => '2026-12-10',
            'scheduled_time' => '10:00',
            'duration_minutes' => null,
            'outcome' => null,
            'owner_membership_id' => $workspace['membership']->id,
            'team_id' => null,
            'contact_id' => $workspace['contact']->id,
            'company_id' => $workspace['company']->id,
            'deal_id' => $workspace['deal']->id,
        ], $overrides);
    }

    private function createActivity(array $workspace, array $overrides = []): Activity
    {
        return Activity::query()->create([
            'organization_id' => $workspace['organization']->id,
            'type' => 'call',
            'title' => 'Activity '.Str::uuid(),
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
            'occurred_at' => null,
            'cancelled_at' => null,
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            'company_id' => $workspace['company']->id,
            'contact_id' => $workspace['contact']->id,
            'deal_id' => $workspace['deal']->id,
            ...$overrides,
        ]);
    }

    private function createMembership(Organization $organization, string $status = 'active'): OrganizationMembership
    {
        return OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => User::factory()->create()->id,
            'status' => $status,
            'joined_at' => now(),
        ]);
    }

    private function createTeam(array $workspace, array $memberIds): Team
    {
        $team = Team::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Team '.Str::uuid(),
            'slug' => 'team-'.Str::uuid(),
            'status' => 'active',
            'created_by_membership_id' => $workspace['membership']->id,
        ]);

        foreach ($memberIds as $memberId) {
            $team->memberships()->attach($memberId);
        }

        return $team;
    }
}
