<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Task;
use App\Models\User;
use App\Services\DefaultPipelineProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class DashboardDataTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_guest_is_redirected_to_login_from_dashboard(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_dashboard_uses_real_user_and_tenant_data(): void
    {
        $workspace = $this->createWorkspace(userName: 'Priya Sharma');
        $this->createLead($workspace, name: 'Real Lead One');
        $this->createDeal($workspace, 'Won', amount: '2500.0000', currency: 'USD');
        $this->createDeal($workspace, 'Proposal', amount: '900.0000', currency: 'USD');
        $foreign = $this->createWorkspace(authenticate: false);
        $this->createLead($foreign, name: 'Foreign Lead');

        $response = $this->get('/?preset=last30');
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame('Priya Sharma', $props['authUser']['name']);
        $this->assertSame(1, $props['summary']['leadsTotal']);
        $this->assertSame(1, $props['summary']['dealsOpen']);
        $this->assertSame(1, $props['summary']['dealsWonTotal']);
        $this->assertSame('Real Lead One', $props['recentLeads'][0]['name']);
        $this->assertSame('Priya Sharma', $props['recentLeads'][0]['ownerName']);
        $this->assertCount(1, $props['recentLeads']);

        $names = collect($props['recentLeads'])->pluck('name');
        $this->assertNotContains('Foreign Lead', $names);
    }

    public function test_dashboard_has_no_dummy_identity_or_metrics(): void
    {
        $workspace = $this->createWorkspace(userName: 'Rahul Verma');

        $response = $this->get('/');
        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard')
            ->where('authUser.name', 'Rahul Verma'));

        $props = $response->viewData('page')['props'];
        $serialized = json_encode($props);
        $this->assertStringNotContainsString('Alex Morgan', $serialized);
        $this->assertStringNotContainsString('Sales Manager', $serialized);
        $this->assertStringNotContainsString('Olivia Martinez', $serialized);
        $this->assertSame(0, $props['summary']['leadsTotal']);
        $this->assertSame([], $props['summary']['wonRevenueInPeriod']);
        $this->assertSame([], $props['recentLeads']);
        $this->assertSame([], $props['recentDeals']);
        $this->assertSame([], $props['myTasks']);
        $this->assertSame([], $props['upcomingActivities']);
    }

    public function test_won_revenue_is_separated_by_currency_on_dashboard(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'Won', amount: '1000.0000', currency: 'USD');
        $this->createDeal($workspace, 'Won', amount: '4000.0000', currency: 'INR');

        $response = $this->get('/?preset=last30');
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $byCurrency = collect($props['summary']['wonRevenueInPeriod'])->keyBy('currency');
        $this->assertSame(1000.0, $byCurrency['USD']['amount']);
        $this->assertSame(4000.0, $byCurrency['INR']['amount']);

        $trendCurrencies = collect($props['revenueTrend']['series'])->pluck('key');
        $this->assertContains('USD', $trendCurrencies);
        $this->assertContains('INR', $trendCurrencies);
    }

    public function test_my_tasks_and_upcoming_activities_are_real_and_filtered(): void
    {
        $workspace = $this->createWorkspace();
        $otherMember = $this->createMembership($workspace['organization']);

        $this->createTask($workspace, [
            'title' => 'My overdue task',
            'status' => 'pending',
            'due_at' => now()->subDay(),
        ]);
        $this->createTask($workspace, [
            'title' => 'My completed task',
            'status' => 'completed',
            'due_at' => now()->addDay(),
            'completed_at' => now(),
        ]);
        $this->createTask($workspace, [
            'title' => 'Someone elses task',
            'status' => 'pending',
            'due_at' => now()->addDay(),
            'assigned_membership_id' => $otherMember->id,
        ]);

        $this->createActivity($workspace, [
            'title' => 'Upcoming call',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
            'occurred_at' => null,
            'cancelled_at' => null,
        ]);
        $this->createActivity($workspace, [
            'title' => 'Past completed call',
            'status' => 'completed',
            'scheduled_at' => now()->subDay(),
            'occurred_at' => now()->subDay(),
            'cancelled_at' => null,
        ]);
        $this->createActivity($workspace, [
            'title' => 'Cancelled call',
            'status' => 'cancelled',
            'scheduled_at' => now()->addDay(),
            'occurred_at' => null,
            'cancelled_at' => now(),
        ]);

        $response = $this->get('/');
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame(['My overdue task'], collect($props['myTasks'])->pluck('title')->all());
        $this->assertTrue($props['myTasks'][0]['overdue']);
        $this->assertSame(1, $props['myTasksOverdueCount']);
        $this->assertSame(1, $props['summary']['tasksPending'] - 1); // one pending belongs to other member
        $this->assertSame(['Upcoming call'], collect($props['upcomingActivities'])->pluck('title')->all());
        $this->assertSame(1, $props['summary']['activitiesUpcoming']);
    }

    public function test_dashboard_date_filter_changes_period_metrics(): void
    {
        $workspace = $this->createWorkspace();
        $oldLead = $this->createLead($workspace);
        $oldLead->forceFill(['created_at' => now()->subDays(20)])->saveQuietly();
        $this->createLead($workspace);

        $today = $this->get('/?preset=today');
        $today->assertOk();
        $this->assertSame(1, $today->viewData('page')['props']['summary']['leadsCreatedInPeriod']);
        $this->assertSame(2, $today->viewData('page')['props']['summary']['leadsTotal']);

        $last30 = $this->get('/?preset=last30');
        $last30->assertOk();
        $this->assertSame(2, $last30->viewData('page')['props']['summary']['leadsCreatedInPeriod']);

        $invalid = $this->get('/?preset=custom&from=2026-12-10&to=2026-12-01');
        $invalid->assertSessionHasErrors(['from']);
    }

    public function test_team_overview_uses_real_owner_names(): void
    {
        $workspace = $this->createWorkspace(userName: 'Owner Person');
        $this->createDeal($workspace, 'Won', amount: '750.0000', currency: 'USD');
        $this->createLead($workspace);

        $response = $this->get('/');
        $response->assertOk();
        $overview = $response->viewData('page')['props']['teamOverview'];

        $this->assertNotEmpty($overview);
        $names = collect($overview)->pluck('ownerName');
        $this->assertContains('Owner Person', $names);
        $this->assertNotContains('Jordan Miller', $names);
        $this->assertNotContains('Sofia Kim', $names);
    }

    public function test_dashboard_lead_analytics_and_task_overview_use_real_counts(): void
    {
        $workspace = $this->createWorkspace();
        $lead = $this->createLead($workspace);
        $lead->forceFill(['status' => 'qualified', 'source' => 'Referral'])->saveQuietly();
        $this->createLead($workspace);
        $this->createTask($workspace, ['status' => 'pending']);
        $this->createTask($workspace, ['status' => 'in_progress']);
        $this->createTask($workspace, ['status' => 'completed', 'completed_at' => now()]);
        $this->createTask($workspace, ['status' => 'cancelled']);

        $response = $this->get('/?preset=last30');
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $byStatus = collect($props['leadAnalytics']['byStatus'])->keyBy('status');
        $this->assertSame(1, $byStatus['new']['count']);
        $this->assertSame(1, $byStatus['qualified']['count']);

        $bySource = collect($props['leadAnalytics']['bySource'])->keyBy('source');
        $this->assertSame(1, $bySource['Referral']['count']);
        $this->assertSame(1, $bySource['Web']['count']);

        $this->assertSame(
            ['pending' => 1, 'inProgress' => 1, 'completed' => 1, 'cancelled' => 1],
            $props['taskOverview']
        );
        $this->assertNull($props['pipeline']['records']);
        $this->assertCount(6, $props['pipeline']['stages']);
    }

    private function createWorkspace(bool $authenticate = true, ?string $userName = null): array
    {
        $user = User::factory()->create($userName ? ['name' => $userName] : []);
        $organization = $authenticate
            ? $this->authenticateWithActiveOrganization($user)
            : $this->createActiveOrganizationFor($user);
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

        return compact('user', 'organization', 'membership', 'company', 'contact', 'pipeline');
    }

    private function createDeal(
        array $workspace,
        string $stageName,
        string $amount = '1000.0000',
        string $currency = 'USD',
    ): Deal {
        $stage = $workspace['pipeline']->stages()
            ->where('name', $stageName)
            ->firstOrFail();

        return Deal::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Deal '.Str::uuid(),
            'pipeline_id' => $workspace['pipeline']->id,
            'stage_id' => $stage->id,
            'company_id' => $workspace['company']->id,
            'primary_contact_id' => $workspace['contact']->id,
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            'priority' => 'medium',
            'amount' => $amount,
            'currency' => $currency,
            'expected_close_date' => now()->addWeek()->toDateString(),
            'closed_at' => ($stage->is_won || $stage->is_lost) ? now() : null,
        ]);
    }

    private function createLead(array $workspace, ?string $name = null): Lead
    {
        return Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => $name ?? ('Lead '.Str::uuid()),
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
        ]);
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
            ...$overrides,
        ]);
    }

    private function createActivity(array $workspace, array $overrides = []): Activity
    {
        return Activity::query()->create([
            'organization_id' => $workspace['organization']->id,
            'type' => 'call',
            'title' => 'Activity '.Str::uuid(),
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            ...$overrides,
        ]);
    }

    private function createMembership(Organization $organization): OrganizationMembership
    {
        return OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }
}
