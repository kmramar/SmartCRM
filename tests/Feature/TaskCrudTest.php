<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Task;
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

class TaskCrudTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_guest_is_redirected_to_login_from_tasks(): void
    {
        $this->get('/tasks')->assertRedirect('/login');
    }

    public function test_index_returns_tenant_scoped_tasks_and_lookup_data(): void
    {
        $workspace = $this->createWorkspace();
        $task = $this->createTask($workspace);
        $foreign = $this->createWorkspace(authenticate: false);
        $this->createTask($foreign);

        $this->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Activities/Index')
                ->where('pageMode', 'tasks')
                ->has('records.data', 1)
                ->where('records.data.0.id', $task->id)
                ->where('records.data.0.recordKind', 'task')
                ->where('records.data.0.status', 'Pending')
                ->where('counts.tasks', 1)
                ->where('counts.pending', 1)
                ->has('companies', 1)
                ->has('contacts', 1)
                ->has('deals', 1)
                ->has('owners', 1)
                ->where('currentMembershipId', $workspace['membership']->id));

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }

    public function test_index_search_filters_sorting_and_pagination(): void
    {
        $workspace = $this->createWorkspace();
        $otherMember = $this->createMembership($workspace['organization']);

        $this->createTask($workspace, ['title' => 'Alpha follow up']);
        $this->createTask($workspace, [
            'title' => 'Beta call prep',
            'task_type' => 'follow_up',
            'status' => 'completed',
            'completed_at' => now(),
            'priority' => 'high',
            'assigned_membership_id' => $otherMember->id,
        ]);

        $this->get(route('tasks.index', ['search' => 'Alpha']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.total', 1)
                ->where('records.data.0.title', 'Alpha follow up'));

        $this->get(route('tasks.index', ['search' => $workspace['company']->name]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.total', 2));

        $this->get(route('tasks.index', ['type' => 'Follow-up']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.total', 1)
                ->where('records.data.0.type', 'Follow-up'));

        $this->get(route('tasks.index', ['status' => 'Completed']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.total', 1)
                ->where('records.data.0.status', 'Completed'));

        $this->get(route('tasks.index', ['priority' => 'High']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.total', 1));

        $this->get(route('tasks.index', ['owner_membership_id' => $otherMember->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.total', 1)
                ->where('records.data.0.title', 'Beta call prep'));

        $this->get(route('tasks.index', ['sort' => 'title', 'direction' => 'desc']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.data.0.title', 'Beta call prep'));

        $this->get(route('tasks.index', ['sort' => 'bogus', 'direction' => 'sideways']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.sort', 'due_at')
                ->where('filters.direction', 'asc'));
    }

    public function test_index_paginates_merged_records(): void
    {
        $workspace = $this->createWorkspace();

        for ($index = 0; $index < 16; $index++) {
            $this->createTask($workspace);
        }

        $this->get(route('tasks.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('records.current_page', 2)
                ->where('records.per_page', 15)
                ->where('records.last_page', 2)
                ->where('records.total', 16)
                ->has('records.data', 1)
                ->where('counts.activities', 16));
    }

    public function test_store_creates_pending_task_with_server_derived_tenant_and_creator(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('tasks.store'), $this->taskPayload($workspace))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame($workspace['organization']->id, $task->organization_id);
        $this->assertSame($workspace['membership']->id, $task->created_by_membership_id);
        $this->assertSame($workspace['membership']->id, $task->assigned_membership_id);
        $this->assertSame($workspace['contact']->id, $task->contact_id);
        $this->assertSame($workspace['company']->id, $task->company_id);
        $this->assertSame($workspace['deal']->id, $task->deal_id);
        $this->assertSame('pending', $task->status);
        $this->assertNull($task->completed_at);
        $this->assertNotNull($task->due_at);
    }

    public function test_store_completed_task_sets_completed_at_and_urgent_priority_is_accepted(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'status' => 'completed',
            'priority' => 'urgent',
        ]))->assertRedirect(route('tasks.index'))->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame('completed', $task->status);
        $this->assertSame('urgent', $task->priority);
        $this->assertNotNull($task->completed_at);
    }

    public function test_store_converts_due_time_from_organization_timezone_to_utc(): void
    {
        $workspace = $this->createWorkspace();
        $workspace['organization']->settings()->update(['timezone' => 'Asia/Kolkata']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'due_date' => '2026-12-10',
            'due_time' => '10:00',
        ]))->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame('2026-12-10 04:30:00', $task->due_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s'));
    }

    public function test_store_validation_rejects_missing_and_invalid_fields(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('tasks.store'), $this->taskPayload($workspace, ['title' => '']))
            ->assertSessionHasErrors(['title']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, ['priority' => 'bogus']))
            ->assertSessionHasErrors(['priority']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, ['status' => 'bogus']))
            ->assertSessionHasErrors(['status']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, ['due_date' => null]))
            ->assertSessionHasErrors(['due_date']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'remind_date' => '2026-12-11',
            'remind_time' => '09:00',
        ]))->assertSessionHasErrors(['remind_date']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'organization_id' => $workspace['organization']->id,
        ]))->assertSessionHasErrors(['organization_id']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_store_rejects_foreign_inactive_or_missing_owners_teams_and_related_records(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);
        $inactive = $this->createMembership($workspace['organization'], status: 'invited');
        $team = $this->createTeam($workspace, [$workspace['membership']->id]);
        $outsider = $this->createMembership($workspace['organization']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'assigned_membership_id' => $foreign['membership']->id,
        ]))->assertSessionHasErrors(['assigned_membership_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'assigned_membership_id' => $inactive->id,
        ]))->assertSessionHasErrors(['assigned_membership_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'assigned_membership_id' => 999999999,
        ]))->assertSessionHasErrors(['assigned_membership_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'team_id' => $foreign['team']->id,
        ]))->assertSessionHasErrors(['team_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'team_id' => $team->id,
            'assigned_membership_id' => $outsider->id,
        ]))->assertSessionHasErrors(['assigned_membership_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'contact_id' => $foreign['contact']->id,
        ]))->assertSessionHasErrors(['contact_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'company_id' => $foreign['company']->id,
        ]))->assertSessionHasErrors(['company_id']);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'deal_id' => $foreign['deal']->id,
        ]))->assertSessionHasErrors(['deal_id']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_store_accepts_team_when_assignee_is_a_team_member(): void
    {
        $workspace = $this->createWorkspace();
        $team = $this->createTeam($workspace, [$workspace['membership']->id]);

        $this->post(route('tasks.store'), $this->taskPayload($workspace, [
            'team_id' => $team->id,
        ]))->assertRedirect(route('tasks.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tasks', ['team_id' => $team->id]);
    }

    public function test_show_returns_selected_task_and_cross_tenant_show_is_404(): void
    {
        $workspace = $this->createWorkspace();
        $task = $this->createTask($workspace);
        $foreign = $this->createWorkspace(authenticate: false);
        $foreignTask = $this->createTask($foreign);

        $this->get(route('tasks.show', $task))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Activities/Index')
                ->where('selectedRecord.kind', 'task')
                ->where('selectedRecord.mode', 'view')
                ->where('selectedRecord.record.id', $task->id)
                ->where('selectedRecord.record.status', 'Pending'));

        $this->get(route('tasks.show', ['task' => $task->id, 'intent' => 'edit']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedRecord.mode', 'edit'));

        $this->get(route('tasks.show', $foreignTask))->assertNotFound();
    }

    public function test_update_changes_fields_and_completion_timestamps_server_side(): void
    {
        $workspace = $this->createWorkspace();
        $task = $this->createTask($workspace);

        $this->put(route('tasks.update', $task), $this->taskPayload($workspace, [
            'title' => 'Updated title',
            'status' => 'completed',
        ]))->assertRedirect(route('tasks.index'))->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame('Updated title', $task->title);
        $this->assertSame('completed', $task->status);
        $this->assertNotNull($task->completed_at);
        $completedAt = $task->completed_at;

        $this->put(route('tasks.update', $task), $this->taskPayload($workspace, [
            'title' => 'Updated title',
            'status' => 'in_progress',
        ]))->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame('in_progress', $task->status);
        $this->assertNull($task->completed_at);
        $this->assertNotSame($completedAt, $task->completed_at);
    }

    public function test_update_and_destroy_reject_cross_tenant_tasks(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);
        $foreignTask = $this->createTask($foreign);

        $this->put(route('tasks.update', $foreignTask), $this->taskPayload($workspace))
            ->assertNotFound();

        $this->delete(route('tasks.destroy', $foreignTask))->assertNotFound();

        $this->assertNotSoftDeleted('tasks', ['id' => $foreignTask->id]);
    }

    public function test_complete_and_reopen_endpoints_manage_completion_timestamp(): void
    {
        $workspace = $this->createWorkspace();
        $task = $this->createTask($workspace);
        $foreign = $this->createWorkspace(authenticate: false);
        $foreignTask = $this->createTask($foreign);

        $this->patch(route('tasks.complete', $foreignTask))->assertNotFound();

        $this->patch(route('tasks.complete', $task))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertNotNull($task->completed_at);

        $this->patch(route('tasks.reopen', $task))
            ->assertRedirect(route('tasks.index'))
            ->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame('pending', $task->status);
        $this->assertNull($task->completed_at);
    }

    public function test_destroy_soft_deletes_task(): void
    {
        $workspace = $this->createWorkspace();
        $task = $this->createTask($workspace);

        $this->delete(route('tasks.destroy', $task))
            ->assertRedirect(route('tasks.index'));

        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
    }

    public function test_database_constraints_reject_invalid_priority_and_lifecycle_and_cross_org_contact(): void
    {
        $workspace = $this->createWorkspace();
        $foreign = $this->createWorkspace(authenticate: false);

        try {
            $this->createTask($workspace, ['priority' => 'bogus']);
            $this->fail('Expected QueryException for invalid priority.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->createTask($workspace, [
                'status' => 'completed',
                'completed_at' => null,
            ]);
            $this->fail('Expected QueryException for completed task without completed_at.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->createTask($workspace, ['contact_id' => $foreign['contact']->id]);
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

    private function taskPayload(array $workspace, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Task '.Str::uuid(),
            'task_type' => 'task',
            'description' => null,
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => '2026-12-10',
            'due_time' => '09:00',
            'remind_date' => null,
            'remind_time' => null,
            'assigned_membership_id' => $workspace['membership']->id,
            'team_id' => null,
            'contact_id' => $workspace['contact']->id,
            'company_id' => $workspace['company']->id,
            'deal_id' => $workspace['deal']->id,
        ], $overrides);
    }

    private function createTask(array $workspace, array $overrides = []): Task
    {
        return Task::query()->create([
            'organization_id' => $workspace['organization']->id,
            'title' => 'Task '.Str::uuid(),
            'status' => 'pending',
            'priority' => 'medium',
            'due_at' => now()->addDay(),
            'assigned_membership_id' => $workspace['membership']->id,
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
