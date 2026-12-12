<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Team;
use App\Models\User;
use App\Services\DefaultPipelineProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class DealCrudTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_index_returns_tenant_scoped_deals_and_lookup_data(): void
    {
        $workspace = $this->createWorkspace();
        $deal = $this->createDeal($workspace);
        $team = $this->createTeam($workspace);
        $foreignWorkspace = $this->createWorkspace(authenticate: false);
        $foreignDeal = $this->createDeal($foreignWorkspace);

        $this->get(route('deals.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Deals/Index')
                ->has('deals.data', 1)
                ->where('deals.data.0.id', $deal->id)
                ->where('deals.data.0.stage.id', $workspace['stage']->id)
                ->where('deals.data.0.pipeline.id', $workspace['pipeline']->id)
                ->where('deals.data.0.company.id', $workspace['company']->id)
                ->where('deals.data.0.contact.id', $workspace['contact']->id)
                ->where('deals.data.0.owner_membership.id', $workspace['membership']->id)
                ->has('pipelines', 1)
                ->where('pipelines.0.id', $workspace['pipeline']->id)
                ->has('pipelines.0.stages', 6)
                ->has('companies', 1)
                ->where('companies.0.id', $workspace['company']->id)
                ->has('contacts', 1)
                ->where('contacts.0.id', $workspace['contact']->id)
                ->where('contacts.0.companies.0.id', $workspace['company']->id)
                ->where('contacts.0.companies.0.is_primary', true)
                ->has('owners', 1)
                ->has('teams', 1)
                ->where('teams.0.id', $team->id)
                ->where('teams.0.owner_membership_ids.0', $workspace['membership']->id)
                ->where('defaultCurrency', null)
                ->where('counts.total', 1)
                ->where('counts.open', 1));

        $this->assertDatabaseHas('deals', ['id' => $foreignDeal->id]);
    }

    public function test_index_paginates_results_and_keeps_tenant_summary(): void
    {
        $workspace = $this->createWorkspace();

        for ($index = 0; $index < 17; $index++) {
            $this->createDeal($workspace);
        }

        $this->get(route('deals.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Deals/Index')
                ->where('deals.current_page', 2)
                ->where('deals.per_page', 15)
                ->where('deals.last_page', 2)
                ->has('deals.data', 2)
                ->where('counts.total', 17)
                ->where('counts.open', 17));
    }

    public function test_store_requires_currency_without_default_and_accepts_optional_close_date(): void
    {
        $workspace = $this->createWorkspace();
        $payload = $this->dealPayload($workspace);
        unset($payload['currency']);

        $this->post(route('deals.store'), $payload)
            ->assertSessionHasErrors(['currency']);
        $this->assertDatabaseCount('deals', 0);

        $this->post(route('deals.store'), [
            ...$payload,
            'currency' => 'cad',
        ])->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();

        $deal = Deal::query()->where('organization_id', $workspace['organization']->id)->firstOrFail();
        $this->assertSame('CAD', $deal->currency);
        $this->assertNull($deal->expected_close_date);
        $this->assertSame($workspace['organization']->id, $deal->organization_id);
        $this->assertSame($workspace['membership']->id, $deal->created_by_membership_id);
        $this->assertNull($deal->closed_at);
    }

    public function test_store_uses_configured_default_currency_and_rejects_server_fields(): void
    {
        $workspace = $this->createWorkspace('EUR');
        $foreignWorkspace = $this->createWorkspace(authenticate: false);
        $payload = $this->dealPayload($workspace);
        unset($payload['currency']);

        $this->post(route('deals.store'), [
            ...$payload,
            'organization_id' => $foreignWorkspace['organization']->id,
            'created_by_membership_id' => $foreignWorkspace['membership']->id,
            'closed_at' => now()->toDateTimeString(),
        ])->assertSessionHasErrors([
            'organization_id',
            'created_by_membership_id',
            'closed_at',
        ]);
        $this->assertDatabaseCount('deals', 0);

        $this->post(route('deals.store'), $payload)
            ->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deals', [
            'organization_id' => $workspace['organization']->id,
            'currency' => 'EUR',
            'created_by_membership_id' => $workspace['membership']->id,
        ]);
    }

    public function test_show_update_and_destroy_are_scoped_and_persist_changes(): void
    {
        $workspace = $this->createWorkspace();
        $deal = $this->createDeal($workspace, ['name' => 'Original deal']);

        $this->get(route('deals.show', $deal))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Deals/Index')
                ->where('selectedDeal.id', $deal->id)
                ->where('selectedDeal.name', 'Original deal'));

        $this->put(route('deals.update', $deal), [
            'name' => 'Changed deal',
            'closed_at' => now()->toDateTimeString(),
        ])->assertSessionHasErrors(['closed_at']);

        $this->put(route('deals.update', $deal), [
            'name' => 'Updated deal',
            'amount' => '500.1200',
            'expected_close_date' => null,
        ])->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'name' => 'Updated deal',
            'amount' => '500.1200',
            'expected_close_date' => null,
        ]);

        $this->delete(route('deals.destroy', $deal))
            ->assertRedirect(route('deals.index'));

        $this->assertSoftDeleted('deals', ['id' => $deal->id]);
    }

    public function test_foreign_tenant_deals_return_not_found_for_all_record_operations(): void
    {
        $workspace = $this->createWorkspace();
        $foreignWorkspace = $this->createWorkspace(authenticate: false);
        $foreignDeal = $this->createDeal($foreignWorkspace);

        $this->get(route('deals.show', $foreignDeal))->assertNotFound();
        $this->put(route('deals.update', $foreignDeal), ['name' => 'Changed'])
            ->assertNotFound();
        $this->delete(route('deals.destroy', $foreignDeal))->assertNotFound();
        $this->patch(route('deals.stage', $foreignDeal), [
            'stage_id' => $workspace['stage']->id,
        ])->assertNotFound();

        $this->assertDatabaseHas('deals', ['id' => $foreignDeal->id]);
    }

    public function test_foreign_tenant_references_are_rejected(): void
    {
        $workspace = $this->createWorkspace();
        $foreignWorkspace = $this->createWorkspace(authenticate: false);
        $foreignTeam = $this->createTeam($foreignWorkspace);
        $foreignLead = $this->createLead($foreignWorkspace);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'pipeline_id' => $foreignWorkspace['pipeline']->id,
            'stage_id' => $foreignWorkspace['stage']->id,
            'company_id' => $foreignWorkspace['company']->id,
            'primary_contact_id' => $foreignWorkspace['contact']->id,
            'owner_membership_id' => $foreignWorkspace['membership']->id,
            'team_id' => $foreignTeam->id,
            'lead_id' => $foreignLead->id,
        ]))->assertSessionHasErrors([
            'pipeline_id',
            'stage_id',
            'company_id',
            'primary_contact_id',
            'owner_membership_id',
            'team_id',
            'lead_id',
        ]);

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_stage_must_match_pipeline_and_contact_must_be_associated_with_company(): void
    {
        $workspace = $this->createWorkspace();
        $anotherPipeline = $this->createPipeline($workspace);
        $anotherStage = $this->createStage($anotherPipeline);
        $anotherCompany = $this->createCompany($workspace);
        $anotherContact = $this->createContact($workspace);
        $anotherContact->syncCompanyAssociations([[
            'company_id' => $anotherCompany->id,
            'is_primary' => true,
        ]]);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'stage_id' => $anotherStage->id,
        ]))->assertSessionHasErrors(['stage_id']);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'primary_contact_id' => $anotherContact->id,
        ]))->assertSessionHasErrors(['primary_contact_id']);

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_invalid_priority_amount_currency_and_close_date_are_rejected(): void
    {
        $workspace = $this->createWorkspace();

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'priority' => 'urgent',
            'amount' => '-0.01',
            'currency' => 'US$',
            'expected_close_date' => 'not-a-date',
        ]))->assertSessionHasErrors([
            'priority',
            'amount',
            'currency',
            'expected_close_date',
        ]);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'amount' => '1000000000000000.0000',
        ]))->assertSessionHasErrors(['amount']);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'amount' => '1.12345',
        ]))->assertSessionHasErrors(['amount']);

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_team_assignment_requires_active_team_membership(): void
    {
        $workspace = $this->createWorkspace();
        $team = $this->createTeam($workspace);
        $otherOwner = $this->createMembership($workspace['organization']);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'team_id' => $team->id,
            'owner_membership_id' => $otherOwner->id,
        ]))->assertSessionHasErrors(['owner_membership_id']);

        $this->post(route('deals.store'), $this->dealPayload($workspace, [
            'team_id' => $team->id,
        ]))->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deals', [
            'organization_id' => $workspace['organization']->id,
            'team_id' => $team->id,
            'owner_membership_id' => $workspace['membership']->id,
        ]);
    }

    public function test_stage_updates_persist_and_manage_closed_at_for_terminal_transitions(): void
    {
        $workspace = $this->createWorkspace();
        $deal = $this->createDeal($workspace);
        $wonStage = $workspace['pipeline']->stages()->where('is_won', true)->firstOrFail();
        $lostStage = $workspace['pipeline']->stages()->where('is_lost', true)->firstOrFail();

        $this->patch(route('deals.stage', $deal), [
            'stage_id' => $wonStage->id,
            'closed_at' => now()->toDateTimeString(),
        ])->assertSessionHasErrors(['closed_at']);

        $this->patch(route('deals.stage', $deal), ['stage_id' => $wonStage->id])
            ->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'stage_id' => $wonStage->id,
        ]);
        $this->assertNotNull($deal->fresh()->closed_at);

        $this->patch(route('deals.stage', $deal->fresh()), [
            'stage_id' => $lostStage->id,
        ])->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'stage_id' => $lostStage->id,
        ]);
        $this->assertNotNull($deal->fresh()->closed_at);

        $this->patch(route('deals.stage', $deal->fresh()), [
            'stage_id' => $workspace['stage']->id,
        ])->assertRedirect(route('deals.index'))
            ->assertSessionHasNoErrors();
        $this->assertNull($deal->fresh()->closed_at);
    }

    public function test_stage_update_rejects_other_pipeline_and_foreign_stages(): void
    {
        $workspace = $this->createWorkspace();
        $deal = $this->createDeal($workspace);
        $anotherPipeline = $this->createPipeline($workspace);
        $anotherStage = $this->createStage($anotherPipeline);
        $foreignWorkspace = $this->createWorkspace(authenticate: false);

        $this->patch(route('deals.stage', $deal), [
            'stage_id' => $anotherStage->id,
        ])->assertSessionHasErrors(['stage_id']);

        $this->patch(route('deals.stage', $deal), [
            'stage_id' => $foreignWorkspace['stage']->id,
        ])->assertSessionHasErrors(['stage_id']);
    }

    private function createWorkspace(
        ?string $defaultCurrency = null,
        bool $authenticate = true
    ): array {
        $user = User::factory()->create();
        $organization = $authenticate
            ? $this->authenticateWithActiveOrganization($user)
            : $this->createActiveOrganizationFor($user);
        $membership = $organization->memberships()->firstOrFail();
        $organization->settings()->create([
            'timezone' => 'UTC',
            'default_currency' => $defaultCurrency,
        ]);
        $pipeline = app(DefaultPipelineProvisioner::class)
            ->provision($organization, $membership);
        $stage = $pipeline->stages()->where('is_won', false)
            ->where('is_lost', false)
            ->firstOrFail();
        $company = $this->createCompany([
            'organization' => $organization,
            'membership' => $membership,
        ]);
        $contact = $this->createContact([
            'organization' => $organization,
            'membership' => $membership,
        ]);
        $contact->syncCompanyAssociations([[
            'company_id' => $company->id,
            'is_primary' => true,
        ]]);

        return compact(
            'user',
            'organization',
            'membership',
            'pipeline',
            'stage',
            'company',
            'contact'
        );
    }

    private function dealPayload(array $workspace, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Deal '.Str::uuid(),
            'pipeline_id' => $workspace['pipeline']->id,
            'stage_id' => $workspace['stage']->id,
            'company_id' => $workspace['company']->id,
            'primary_contact_id' => $workspace['contact']->id,
            'owner_membership_id' => $workspace['membership']->id,
            'amount' => '1200.5000',
            'currency' => 'CAD',
            'expected_close_date' => null,
        ], $overrides);
    }

    private function createDeal(array $workspace, array $overrides = []): Deal
    {
        return Deal::query()->create([
            ...$this->dealPayload($workspace, $overrides),
            'organization_id' => $workspace['organization']->id,
            'created_by_membership_id' => $workspace['membership']->id,
        ]);
    }

    private function createPipeline(array $workspace): Pipeline
    {
        return $workspace['organization']->pipelines()->create([
            'name' => 'Pipeline '.Str::uuid(),
            'is_default' => false,
            'is_active' => true,
            'created_by_membership_id' => $workspace['membership']->id,
        ]);
    }

    private function createStage(Pipeline $pipeline): PipelineStage
    {
        return $pipeline->stages()->create([
            'name' => 'Stage '.Str::uuid(),
            'sort_order' => 1,
            'probability' => null,
            'is_won' => false,
            'is_lost' => false,
        ]);
    }

    private function createCompany(array $workspace): Company
    {
        return Company::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Company '.Str::uuid(),
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            'status' => 'active',
        ]);
    }

    private function createContact(array $workspace): Contact
    {
        return Contact::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Contact '.Str::uuid(),
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            'status' => 'active',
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

    private function createTeam(array $workspace): Team
    {
        $team = Team::query()->create([
            'organization_id' => $workspace['organization']->id,
            'name' => 'Team '.Str::uuid(),
            'slug' => 'team-'.Str::uuid(),
            'status' => 'active',
            'created_by_membership_id' => $workspace['membership']->id,
        ]);
        $team->memberships()->attach($workspace['membership']->id);

        return $team;
    }

    private function createLead(array $workspace): Lead
    {
        return Lead::query()->create([
            'organization_id' => $workspace['organization']->id,
            'full_name' => 'Lead '.Str::uuid(),
            'owner_membership_id' => $workspace['membership']->id,
            'created_by_membership_id' => $workspace['membership']->id,
            'status' => 'new',
        ]);
    }
}
