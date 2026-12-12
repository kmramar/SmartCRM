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
use App\Models\Team;
use App\Models\User;
use App\Services\DefaultPipelineProvisioner;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class ReportsPageTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_guest_is_redirected_to_login_from_reports_and_export(): void
    {
        $this->get('/reports')->assertRedirect('/login');
        $this->get('/reports/export')->assertRedirect('/login');
    }

    public function test_authenticated_member_can_open_reports_with_tenant_scoped_data(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'Won', amount: '1000.0000', currency: 'USD');
        $foreign = $this->createWorkspace(authenticate: false);
        $this->createDeal($foreign, 'Won', amount: '999999.0000', currency: 'USD');

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Reports/Index')
                ->where('activeReport', 'pipeline')
                ->where('summary.leadsTotal', 0)
                ->where('summary.timezone', 'UTC')
                ->has('options.owners', 1)
                ->has('options.pipelines.0.stages', 6)
                ->where('report.wonInPeriod', 1));
    }

    public function test_pipeline_report_aggregates_by_stage_using_won_lost_flags(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'New', amount: '100.0000');
        $this->createDeal($workspace, 'Proposal', amount: '200.0000');
        $this->createDeal($workspace, 'Won', amount: '300.0000');
        $this->createDeal($workspace, 'Lost', amount: '400.0000');

        $response = $this->get(route('reports.index', ['report' => 'pipeline', 'preset' => 'all']));
        $response->assertOk();
        $report = $response->viewData('page')['props']['report'];
        $summary = $response->viewData('page')['props']['summary'];

        $this->assertSame(2, $summary['dealsOpen']);
        $this->assertSame(1, $summary['dealsWonTotal']);
        $this->assertSame(1, $report['wonInPeriod']);
        $this->assertSame(1, $report['lostInPeriod']);

        $stages = collect($report['stages'])->keyBy('name');
        $this->assertSame(1, $stages['New']['count']);
        $this->assertSame(200.0, $stages['Proposal']['amountsByCurrency'][0]['amount']);
        $this->assertTrue($stages['Won']['isWon']);
        $this->assertTrue($stages['Lost']['isLost']);
        $this->assertNull($stages['New']['probability']);
    }

    public function test_pipeline_report_includes_zero_deal_stages_with_pipeline_scope(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'New', amount: '100.0000');

        $response = $this->get(route('reports.index', ['report' => 'pipeline', 'preset' => 'all']));
        $response->assertOk();
        $report = $response->viewData('page')['props']['report'];

        $this->assertCount(6, $report['stages']);
        $stages = collect($report['stages'])->keyBy('name');
        $this->assertSame(1, $stages['New']['count']);
        $this->assertSame(0, $stages['Won']['count']);
        $this->assertSame([], $stages['Won']['amountsByCurrency']);
        $this->assertSame('Sales Pipeline', $stages['New']['pipelineName']);
        $this->assertSame('Sales Pipeline', $stages['Qualified']['pipelineName']);
    }

    public function test_revenue_is_grouped_by_currency_and_never_combined(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'Won', amount: '1000.0000', currency: 'USD');
        $this->createDeal($workspace, 'Won', amount: '2000.0000', currency: 'USD');
        $this->createDeal($workspace, 'Won', amount: '5000.0000', currency: 'INR');
        $this->createDeal($workspace, 'Proposal', amount: '7000.0000', currency: 'USD');

        $response = $this->get(route('reports.index', ['report' => 'revenue', 'preset' => 'last30']));
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $byCurrency = collect($props['report']['byCurrency'])->keyBy('currency');
        $this->assertSame(3000.0, $byCurrency['USD']['amount']);
        $this->assertSame(2, $byCurrency['USD']['count']);
        $this->assertSame(1500.0, $byCurrency['USD']['average']);
        $this->assertSame(5000.0, $byCurrency['INR']['amount']);

        $summaryByCurrency = collect($props['summary']['wonRevenueInPeriod'])->keyBy('currency');
        $this->assertSame(3000.0, $summaryByCurrency['USD']['amount']);
        $this->assertSame(5000.0, $summaryByCurrency['INR']['amount']);

        $this->assertSame(3, $props['report']['wonInPeriod']);
        $this->assertSame(100.0, $props['report']['winRate']);
    }

    public function test_forecast_handles_null_expected_close_dates_and_null_probabilities(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'Proposal', amount: '1000.0000', expectedCloseDate: now()->subDay()->toDateString());
        $this->createDeal($workspace, 'Negotiation', amount: '2000.0000', expectedCloseDate: null);
        $this->createDeal($workspace, 'Won', amount: '3000.0000');

        $response = $this->get(route('reports.index', ['report' => 'forecast']));
        $response->assertOk();
        $report = $response->viewData('page')['props']['report'];

        $this->assertFalse($report['weightedAvailable']);
        $this->assertSame([], $report['weightedByCurrency']);
        $this->assertStringContainsString('unweighted', $report['note']);

        $buckets = collect($report['buckets'])->keyBy('label');
        $this->assertSame(1, $buckets['Overdue expected close']['count']);
        $this->assertSame(1, $buckets['No expected close date']['count']);
        $this->assertSame(2, collect($report['stages'])->sum('count'));
    }

    public function test_lead_conversion_uses_cohort_definition(): void
    {
        $workspace = $this->createWorkspace();

        for ($index = 0; $index < 3; $index++) {
            $this->createLead($workspace, createdAt: now()->subDays(2));
        }
        $this->createLead($workspace, createdAt: now()->subDays(2), converted: true);

        $response = $this->get(route('reports.index', ['report' => 'leads', 'preset' => 'last30']));
        $response->assertOk();
        $report = $response->viewData('page')['props']['report'];

        $this->assertSame(4, $report['createdInPeriod']);
        $this->assertSame(1, $report['convertedInPeriod']);
        $this->assertSame(25.0, $report['conversionRate']);
        $this->assertStringContainsString('Leads converted during the selected period', $report['conversionDefinition']);

        $byStatus = collect($report['byStatus'])->keyBy('status');
        $this->assertSame(3, $byStatus['new']['count']);
        $this->assertSame(1, $byStatus['converted']['count']);
    }

    public function test_tasks_and_activities_reports_use_period_and_overdue_logic(): void
    {
        $workspace = $this->createWorkspace();
        $this->createTask($workspace, ['status' => 'pending', 'due_at' => now()->subDay()]);
        $this->createTask($workspace, [
            'status' => 'completed',
            'due_at' => now()->addDay(),
            'completed_at' => now(),
            'priority' => 'urgent',
        ]);
        $this->createActivity($workspace, [
            'type' => 'call',
            'status' => 'completed',
            'scheduled_at' => null,
            'occurred_at' => now(),
            'cancelled_at' => null,
            'duration_minutes' => 30,
            'outcome' => 'Reached out',
        ]);
        $this->createActivity($workspace, [
            'type' => 'meeting',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
            'occurred_at' => null,
            'cancelled_at' => null,
        ]);

        $tasksResponse = $this->get(route('reports.index', ['report' => 'tasks', 'preset' => 'last30']));
        $tasksResponse->assertOk();
        $taskReport = $tasksResponse->viewData('page')['props']['report'];
        $this->assertSame(1, $taskReport['counts']['pending']);
        $this->assertSame(1, $taskReport['counts']['completed']);
        $this->assertSame(1, $taskReport['counts']['completedInPeriod']);
        $this->assertSame(1, $taskReport['counts']['overdue']);

        $activitiesResponse = $this->get(route('reports.index', ['report' => 'activities', 'preset' => 'last30']));
        $activitiesResponse->assertOk();
        $activityReport = $activitiesResponse->viewData('page')['props']['report'];
        $this->assertSame(1, $activityReport['completedInPeriod']);
        $this->assertSame(30, $activityReport['totalDurationMinutes']);
        $this->assertSame(100.0, $activityReport['outcomeRate']);
        $byType = collect($activityReport['byType'])->keyBy('type');
        $this->assertSame(1, $byType['call']['completed']);
        $this->assertSame(1, $byType['meeting']['scheduled']);
    }

    public function test_owner_and_team_filters_narrow_results_and_foreign_ids_are_rejected(): void
    {
        $workspace = $this->createWorkspace();
        $otherMember = $this->createMembership($workspace['organization']);
        $team = $this->createTeam($workspace, [$otherMember->id]);
        $foreign = $this->createWorkspace(authenticate: false);

        $this->createLead($workspace, owner: $workspace['membership']);
        $this->createLead($workspace, owner: $otherMember, teamId: $team->id);

        $owned = $this->get(route('reports.index', [
            'report' => 'leads',
            'preset' => 'last30',
            'owner_membership_id' => $otherMember->id,
        ]))->assertOk();
        $this->assertSame(1, $owned->viewData('page')['props']['report']['createdInPeriod']);

        $teamed = $this->get(route('reports.index', [
            'report' => 'leads',
            'preset' => 'last30',
            'team_id' => $team->id,
        ]))->assertOk();
        $this->assertSame(1, $teamed->viewData('page')['props']['report']['createdInPeriod']);

        $this->get(route('reports.index', ['owner_membership_id' => $foreign['membership']->id]))
            ->assertSessionHasErrors(['owner_membership_id']);

        $this->get(route('reports.index', ['team_id' => $foreign['team']->id]))
            ->assertSessionHasErrors(['team_id']);
    }

    public function test_invalid_custom_date_ranges_are_rejected(): void
    {
        $workspace = $this->createWorkspace();

        $this->get(route('reports.index', [
            'preset' => 'custom',
            'from' => '2026-12-10',
            'to' => '2026-12-01',
        ]))->assertSessionHasErrors(['from']);

        $this->get(route('reports.index', [
            'preset' => 'custom',
            'from' => 'not-a-date',
            'to' => '2026-12-01',
        ]))->assertSessionHasErrors(['from']);

        $this->get(route('reports.index', [
            'preset' => 'custom',
            'from' => '2020-01-01',
            'to' => '2026-12-01',
        ]))->assertSessionHasErrors(['to']);
    }

    public function test_organization_timezone_boundaries_are_respected(): void
    {
        $workspace = $this->createWorkspace(timezone: 'Asia/Kolkata');
        $startOfTodayIst = Carbon::today('Asia/Kolkata')->addHour(); // 01:00 IST today
        $justBefore = Carbon::today('Asia/Kolkata')->subHour(); // 23:00 IST yesterday

        $this->createLead($workspace, createdAt: $startOfTodayIst->copy()->setTimezone('UTC'));
        $this->createLead($workspace, createdAt: $justBefore->copy()->setTimezone('UTC'));

        $response = $this->get(route('reports.index', ['report' => 'leads', 'preset' => 'today']));
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame('Asia/Kolkata', $props['summary']['timezone']);
        $this->assertSame(1, $props['report']['createdInPeriod']);
    }

    public function test_empty_organization_reports_zero_values(): void
    {
        $this->createWorkspace();

        $response = $this->get(route('reports.index', ['report' => 'revenue']));
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame(0, $props['summary']['leadsTotal']);
        $this->assertNull($props['summary']['conversionRate']);
        $this->assertSame([], $props['summary']['wonRevenueInPeriod']);
        $this->assertSame(0, $props['report']['wonInPeriod']);
        $this->assertNull($props['report']['winRate']);
    }

    public function test_csv_export_is_tenant_scoped_and_escapes_formula_injection(): void
    {
        $workspace = $this->createWorkspace();
        $this->createDeal($workspace, 'Won', amount: '1234.0000', currency: 'USD');
        $this->createLead($workspace, source: '=2+5+cmd');
        $foreign = $this->createWorkspace(authenticate: false);
        $this->createDeal($foreign, 'Won', amount: '987654.0000', currency: 'USD');

        $revenue = $this->get(route('reports.export', ['report' => 'revenue', 'preset' => 'last30']));
        $revenue->assertOk();
        $revenue->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $revenueContent = $revenue->streamedContent();
        $this->assertStringContainsString('SmartCRM Revenue Report', $revenueContent);
        $this->assertStringContainsString('USD', $revenueContent);
        $this->assertStringContainsString('1234', $revenueContent);
        $this->assertStringNotContainsString('987654', $revenueContent);

        $leads = $this->get(route('reports.export', ['report' => 'leads', 'preset' => 'last30']));
        $leads->assertOk();
        $this->assertStringContainsString("'=2+5+cmd", $leads->streamedContent());
    }

    private function createWorkspace(bool $authenticate = true, string $timezone = 'UTC'): array
    {
        $user = User::factory()->create();
        $organization = $authenticate
            ? $this->authenticateWithActiveOrganization($user)
            : $this->createActiveOrganizationFor($user);
        $membership = $organization->memberships()->firstOrFail();
        $organization->settings()->create([
            'timezone' => $timezone,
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
        $team = $this->createTeam([
            'organization' => $organization,
            'membership' => $membership,
        ], []);

        return compact('user', 'organization', 'membership', 'company', 'contact', 'pipeline', 'team');
    }

    private function createDeal(
        array $workspace,
        string $stageName,
        string $amount = '1000.0000',
        string $currency = 'USD',
        ?string $expectedCloseDate = 'USE_DEFAULT',
    ): Deal {
        $stage = $workspace['pipeline']->stages()
            ->where('name', $stageName)
            ->firstOrFail();
        $isClosed = $stage->is_won || $stage->is_lost;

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
            'expected_close_date' => $expectedCloseDate === 'USE_DEFAULT'
                ? now()->addWeek()->toDateString()
                : $expectedCloseDate,
            'closed_at' => $isClosed ? now() : null,
        ]);
    }

    private function createLead(
        array $workspace,
        ?OrganizationMembership $owner = null,
        ?int $teamId = null,
        ?\DateTimeInterface $createdAt = null,
        bool $converted = false,
        ?string $source = null,
    ): Lead {
        $owner ??= $workspace['membership'];
        $lead = Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'team_id' => $teamId,
            'full_name' => 'Lead '.Str::uuid(),
            'source' => $source ?? 'Web',
            'status' => $converted ? 'converted' : 'new',
            'owner_membership_id' => $owner->id,
            'created_by_membership_id' => $owner->id,
            'converted_contact_id' => $converted ? $workspace['contact']->id : null,
            'converted_company_id' => null,
            'converted_at' => $converted ? now()->subDay() : null,
        ]);

        if ($createdAt !== null) {
            $lead->forceFill(['created_at' => $createdAt])->saveQuietly();
            $lead->refresh();
        }

        return $lead;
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
