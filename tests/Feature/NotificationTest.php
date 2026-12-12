<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Services\DefaultPipelineProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_lead_assignment_on_create_notifies_assignee(): void
    {
        $workspace = $this->createWorkspace();
        $assignee = $this->createMember($workspace['organization']);

        $this->post(route('leads.store'), $this->leadPayload($assignee, [
            'full_name' => 'Assigned Lead',
        ]))->assertRedirect(route('leads.index'))->assertSessionHasNoErrors();

        $notifications = $assignee->user->notifications()->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('lead_assigned', $notifications[0]->data['type']);
        $this->assertSame((int) $workspace['organization']->id, $notifications[0]->data['organization_id']);
        $this->assertStringContainsString('Assigned Lead', $notifications[0]->data['message']);
    }

    public function test_lead_reassignment_notifies_only_the_new_owner(): void
    {
        $workspace = $this->createWorkspace();
        $firstOwner = $this->createMember($workspace['organization']);
        $secondOwner = $this->createMember($workspace['organization']);

        $this->post(route('leads.store'), $this->leadPayload($firstOwner))
            ->assertRedirect(route('leads.index'));
        $this->assertSame(1, $firstOwner->user->notifications()->count());

        $lead = $workspace['organization']->leads()->firstOrFail();

        // Unchanged owner: no additional notification.
        $this->put(route('leads.update', $lead), $this->leadPayload($firstOwner))
            ->assertRedirect(route('leads.index'));
        $this->assertSame(1, $firstOwner->user->notifications()->count());
        $this->assertSame(0, $secondOwner->user->notifications()->count());

        // Reassignment: only the new owner is notified.
        $this->put(route('leads.update', $lead), $this->leadPayload($secondOwner))
            ->assertRedirect(route('leads.index'));
        $this->assertSame(1, $firstOwner->user->notifications()->count());
        $this->assertSame(1, $secondOwner->user->notifications()->count());
    }

    public function test_self_assignment_does_not_create_notification(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('leads.store'), $this->leadPayload($workspace['membership']))
            ->assertRedirect(route('leads.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $workspace['user']->notifications()->count());
    }

    public function test_deal_assignment_on_create_notifies_assignee(): void
    {
        $workspace = $this->createWorkspace();
        $assignee = $this->createMember($workspace['organization']);
        $stage = $workspace['pipeline']->stages()->orderBy('sort_order')->firstOrFail();

        $this->post(route('deals.store'), [
            'name' => 'Assigned Deal',
            'pipeline_id' => $workspace['pipeline']->id,
            'stage_id' => $stage->id,
            'company_id' => $workspace['company']->id,
            'primary_contact_id' => $workspace['contact']->id,
            'owner_membership_id' => $assignee->id,
            'amount' => '900.0000',
            'currency' => 'USD',
            'expected_close_date' => null,
        ])->assertRedirect(route('deals.index'))->assertSessionHasNoErrors();

        $notifications = $assignee->user->notifications()->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('deal_assigned', $notifications[0]->data['type']);
        $this->assertStringContainsString('Assigned Deal', $notifications[0]->data['message']);
    }

    public function test_task_assignment_on_create_notifies_assignee(): void
    {
        $workspace = $this->createWorkspace();
        $assignee = $this->createMember($workspace['organization']);

        $this->post(route('tasks.store'), [
            'title' => 'Assigned Task',
            'task_type' => 'task',
            'description' => null,
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => '2026-12-10',
            'due_time' => '09:00',
            'remind_date' => null,
            'remind_time' => null,
            'assigned_membership_id' => $assignee->id,
            'team_id' => null,
            'contact_id' => null,
            'company_id' => null,
            'deal_id' => null,
        ])->assertRedirect(route('tasks.index'))->assertSessionHasNoErrors();

        $notifications = $assignee->user->notifications()->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('task_assigned', $notifications[0]->data['type']);
        $this->assertStringContainsString('Assigned Task', $notifications[0]->data['message']);
    }

    public function test_invitation_notifies_existing_user_account(): void
    {
        $workspace = $this->createWorkspace();
        $invitee = User::factory()->create();

        $this->post('/settings/members/invite', ['email' => $invitee->email])
            ->assertSessionHasNoErrors();

        $notifications = $invitee->fresh()->notifications()->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('organization_invitation', $notifications[0]->data['type']);
        $this->assertSame((int) $workspace['organization']->id, $notifications[0]->data['organization_id']);
    }

    public function test_unread_count_persists_and_mark_as_read_updates_database(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace['organization']);

        $member->user->notify(new CrmNotification(
            type: 'task_assigned',
            title: 'Task assigned to you',
            message: 'A task was assigned to you.',
            url: '/tasks',
            organizationId: (int) $workspace['organization']->id,
        ));

        $this->actingAs($member->user);
        $this->withSession(['active_organization_id' => $workspace['organization']->id]);

        $props = $this->get('/workspace')->viewData('page')['props'];
        $this->assertSame(1, $props['notificationCenter']['unreadCount']);
        $this->assertFalse($props['notificationCenter']['items'][0]['read']);
        $notificationId = $props['notificationCenter']['items'][0]['id'];

        $this->post("/notifications/{$notificationId}/read")->assertRedirect();

        $this->assertNotNull($member->user->notifications()->whereKey($notificationId)->firstOrFail()->read_at);

        $props = $this->get('/workspace')->viewData('page')['props'];
        $this->assertSame(0, $props['notificationCenter']['unreadCount']);
        $this->assertTrue($props['notificationCenter']['items'][0]['read']);
    }

    public function test_mark_all_read_only_affects_active_organization(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace['organization']);
        $foreignOrganization = $this->createActiveOrganizationFor($member->user);

        $member->user->notify(new CrmNotification(
            type: 'task_assigned',
            title: 'Active org task',
            message: 'In the active organization.',
            url: '/tasks',
            organizationId: (int) $workspace['organization']->id,
        ));
        $member->user->notify(new CrmNotification(
            type: 'task_assigned',
            title: 'Foreign org task',
            message: 'In another organization.',
            url: '/tasks',
            organizationId: (int) $foreignOrganization->id,
        ));

        $this->actingAs($member->user);
        $this->withSession(['active_organization_id' => $workspace['organization']->id]);

        // Listing is scoped to the active organization.
        $props = $this->get('/workspace')->viewData('page')['props'];
        $this->assertSame(1, $props['notificationCenter']['unreadCount']);
        $this->assertSame(['Active org task'], array_column($props['notificationCenter']['items'], 'title'));

        $this->post('/notifications/read-all')->assertRedirect();

        $byTitle = $member->user->notifications()->get()
            ->keyBy(fn ($notification) => $notification->data['title']);
        $this->assertNotNull($byTitle['Active org task']->read_at);
        $this->assertNull($byTitle['Foreign org task']->read_at);
    }

    public function test_cannot_mark_another_users_notification_as_read(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace['organization']);

        $member->user->notify(new CrmNotification(
            type: 'lead_assigned',
            title: 'Lead assigned to you',
            message: 'Private notification.',
            url: '/leads',
            organizationId: (int) $workspace['organization']->id,
        ));
        $notification = $member->user->notifications()->firstOrFail();

        // Still authenticated as the organization admin from setup.
        $this->post("/notifications/{$notification->getKey()}/read")->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    private function createWorkspace(): array
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $organization->memberships()->firstOrFail();
        $organization->settings()->create([
            'timezone' => 'UTC',
            'default_currency' => 'USD',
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

        return [
            'user' => $user,
            'organization' => $organization,
            'membership' => $membership,
            'pipeline' => $pipeline,
            'company' => $company,
            'contact' => $contact,
        ];
    }

    private function createMember($organization): OrganizationMembership
    {
        return OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }

    private function leadPayload(OrganizationMembership $owner, array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Lead '.Str::uuid(),
            'email' => 'lead-'.Str::uuid().'@example.com',
            'phone' => '+1-555-0100',
            'company_name' => 'Prospect Company',
            'source' => 'Referral',
            'status' => 'qualified',
            'owner_membership_id' => $owner->id,
            'team_id' => null,
        ], $overrides);
    }
}
