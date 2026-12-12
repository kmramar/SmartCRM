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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class PipelineDatabaseTest extends TestCase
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
        $this->assertTrue(Schema::hasTable('pipelines'));
        $this->assertTrue(Schema::hasTable('pipeline_stages'));
        $this->assertTrue(Schema::hasTable('deals'));
    }

    public function test_default_pipeline_provisioning_is_ordered_idempotent_and_probability_free(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $organization->memberships()->firstOrFail();
        $provisioner = app(DefaultPipelineProvisioner::class);

        $pipeline = $provisioner->provision($organization, $membership);
        $again = $provisioner->provision($organization, $membership);
        $stages = $pipeline->stages()->get();

        $this->assertSame($pipeline->id, $again->id);
        $this->assertSame(1, $organization->pipelines()->count());
        $this->assertSame(
            ['New', 'Qualified', 'Proposal', 'Negotiation', 'Won', 'Lost'],
            $stages->pluck('name')->all()
        );
        $this->assertSame([1, 2, 3, 4, 5, 6], $stages->pluck('sort_order')->all());
        $this->assertSame([null, null, null, null, null, null], $stages->pluck('probability')->all());
        $this->assertSame([false, false, false, false, true, false], $stages->pluck('is_won')->all());
        $this->assertSame([false, false, false, false, false, true], $stages->pluck('is_lost')->all());
        $this->assertTrue($pipeline->creatorMembership->is($membership));
    }

    public function test_pipeline_stage_relationship_assigns_tenant_and_orders_custom_stages(): void
    {
        [$organization, $membership] = $this->createTenant();
        $pipeline = $this->createPipeline($organization, $membership);

        $secondStage = $pipeline->stages()->create([
            'name' => 'Second',
            'sort_order' => 20,
            'probability' => null,
        ]);
        $firstStage = $pipeline->stages()->create([
            'name' => 'First',
            'sort_order' => 10,
            'probability' => null,
        ]);

        $this->assertSame($organization->id, $firstStage->organization_id);
        $this->assertSame($pipeline->id, $firstStage->pipeline_id);
        $this->assertSame(
            [$firstStage->id, $secondStage->id],
            $pipeline->stages()->pluck('id')->all()
        );
    }

    public function test_deal_creation_resolves_tenant_safe_relationships(): void
    {
        [$organization, $membership] = $this->createTenant();
        $pipeline = $this->createPipeline($organization, $membership, true);
        $stage = $pipeline->stages()->create([
            'name' => 'Discovery',
            'sort_order' => 1,
            'probability' => null,
        ]);
        $company = $this->createCompany($organization, $membership);
        $contact = $this->createContact($organization, $membership);
        $this->associate($organization, $contact, $company);
        $lead = $this->createLead($organization, $membership);
        $team = $this->createTeam($organization, $membership);

        $deal = $this->createDeal(
            $organization,
            $pipeline,
            $stage,
            $company,
            $contact,
            $membership,
            [
                'team_id' => $team->id,
                'lead_id' => $lead->id,
                'amount' => '12345.6700',
                'currency' => 'CAD',
            ]
        );

        $this->assertTrue($deal->organization->is($organization));
        $this->assertTrue($deal->team->is($team));
        $this->assertTrue($deal->pipeline->is($pipeline));
        $this->assertTrue($deal->stage->is($stage));
        $this->assertTrue($deal->company->is($company));
        $this->assertTrue($deal->contact->is($contact));
        $this->assertTrue($deal->lead->is($lead));
        $this->assertTrue($deal->ownerMembership->is($membership));
        $this->assertTrue($deal->creatorMembership->is($membership));
        $this->assertTrue($organization->deals->contains('id', $deal->id));
        $this->assertTrue($pipeline->deals->contains('id', $deal->id));
        $this->assertTrue($stage->deals->contains('id', $deal->id));
        $this->assertTrue($company->deals->contains('id', $deal->id));
        $this->assertTrue($contact->deals->contains('id', $deal->id));
        $this->assertTrue($lead->deals->contains('id', $deal->id));
        $this->assertTrue($team->deals->contains('id', $deal->id));
        $this->assertTrue($membership->ownedDeals->contains('id', $deal->id));
        $this->assertSame('12345.6700', $deal->amount);
        $this->assertSame('CAD', $deal->currency);
    }

    public function test_pipeline_stage_owner_team_and_company_contact_foreign_keys_reject_invalid_tenant_links(): void
    {
        [$organization, $membership] = $this->createTenant();
        [$foreignOrganization, $foreignMembership] = $this->createTenant();

        $pipeline = $this->createPipeline($organization, $membership);
        $stage = $this->createStage($pipeline);
        $anotherPipeline = $this->createPipeline($organization, $membership);
        $foreignPipeline = $this->createPipeline($foreignOrganization, $foreignMembership);
        $foreignStage = $this->createStage($foreignPipeline);
        $company = $this->createCompany($organization, $membership);
        $contact = $this->createContact($organization, $membership);
        $foreignCompany = $this->createCompany($foreignOrganization, $foreignMembership);
        $foreignContact = $this->createContact($foreignOrganization, $foreignMembership);
        $this->associate($organization, $contact, $company);
        $this->associate($foreignOrganization, $foreignContact, $foreignCompany);
        $foreignLead = $this->createLead($foreignOrganization, $foreignMembership);
        $nonTeamOwner = $this->createMembership($organization);
        $team = $this->createTeam($organization, $membership);

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $company,
                $contact,
                $foreignMembership
            ),
            'deals_owner_membership_foreign'
        );

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $foreignCompany,
                $foreignContact,
                $membership
            ),
            'deals_contact_company_foreign'
        );

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $foreignStage,
                $company,
                $contact,
                $membership
            ),
            'deals_pipeline_stage_foreign'
        );

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $foreignPipeline,
                $foreignStage,
                $company,
                $contact,
                $membership
            ),
            'deals_pipeline_foreign'
        );

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $this->createStage($anotherPipeline),
                $company,
                $contact,
                $membership
            ),
            'deals_pipeline_stage_foreign'
        );

        $unlinkedContact = $this->createContact($organization, $membership);
        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $company,
                $unlinkedContact,
                $membership
            ),
            'deals_contact_company_foreign'
        );

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $company,
                $contact,
                $membership,
                ['lead_id' => $foreignLead->id]
            ),
            'deals_lead_foreign'
        );

        $this->assertMysqlConstraintViolation(
            1452,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $company,
                $contact,
                $nonTeamOwner,
                ['team_id' => $team->id]
            ),
            'deals_team_owner_membership_foreign'
        );
    }

    public function test_unique_default_pipeline_and_stage_order_and_terminal_constraints_are_enforced(): void
    {
        [$organization, $membership] = $this->createTenant();
        $defaultPipeline = app(DefaultPipelineProvisioner::class)
            ->provision($organization, $membership);

        $this->assertMysqlConstraintViolation(
            1062,
            fn () => $this->createPipeline($organization, $membership, true, 'Other Default'),
            'pipelines_default_organization_unique'
        );

        $pipeline = $this->createPipeline($organization, $membership);
        $stage = $this->createStage($pipeline, [
            'sort_order' => 1,
            'is_won' => true,
        ]);
        $this->createStage($pipeline, [
            'sort_order' => 2,
            'is_lost' => true,
        ]);

        $this->assertMysqlConstraintViolation(
            1062,
            fn () => $this->createStage($pipeline, ['sort_order' => 1, 'name' => 'Duplicate Order']),
            'pipeline_stages_pipeline_order_unique'
        );

        $this->assertMysqlConstraintViolation(
            1062,
            fn () => $this->createStage($pipeline, [
                'sort_order' => 3,
                'name' => 'Second Won',
                'is_won' => true,
            ]),
            'pipeline_stages_one_won_per_pipeline_unique'
        );

        $this->assertMysqlConstraintViolation(
            1062,
            fn () => $this->createStage($pipeline, [
                'sort_order' => 4,
                'name' => 'Second Lost',
                'is_lost' => true,
            ]),
            'pipeline_stages_one_lost_per_pipeline_unique'
        );

        $this->assertMysqlConstraintViolation(
            3819,
            fn () => $this->createStage($pipeline, [
                'sort_order' => 5,
                'name' => 'Invalid Terminal',
                'is_won' => true,
                'is_lost' => true,
            ]),
            'pipeline_stages_terminal_check'
        );

        $this->assertMysqlConstraintViolation(
            3819,
            fn () => $this->createStage($pipeline, [
                'sort_order' => 6,
                'name' => 'Invalid Probability',
                'probability' => 101,
            ]),
            'pipeline_stages_probability_check'
        );

        $this->assertTrue($defaultPipeline->is_default);
        $this->assertSame(1, $stage->sort_order);
    }

    public function test_deal_priority_and_amount_checks_are_enforced(): void
    {
        [$organization, $membership] = $this->createTenant();
        $pipeline = $this->createPipeline($organization, $membership);
        $stage = $this->createStage($pipeline);
        $company = $this->createCompany($organization, $membership);
        $contact = $this->createContact($organization, $membership);
        $this->associate($organization, $contact, $company);

        $this->assertMysqlConstraintViolation(
            3819,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $company,
                $contact,
                $membership,
                ['priority' => 'urgent']
            ),
            'deals_priority_check'
        );

        $this->assertMysqlConstraintViolation(
            3819,
            fn () => $this->createDeal(
                $organization,
                $pipeline,
                $stage,
                $company,
                $contact,
                $membership,
                ['amount' => '-0.0001']
            ),
            'deals_amount_check'
        );
    }

    public function test_referenced_records_are_restrictively_deleted_and_soft_deletes_are_preserved(): void
    {
        [$organization, $membership] = $this->createTenant();
        $pipeline = $this->createPipeline($organization, $membership);
        $stage = $this->createStage($pipeline);
        $company = $this->createCompany($organization, $membership);
        $contact = $this->createContact($organization, $membership);
        $this->associate($organization, $contact, $company);
        $deal = $this->createDeal(
            $organization,
            $pipeline,
            $stage,
            $company,
            $contact,
            $membership
        );

        $this->assertMysqlConstraintViolation(1451, fn () => $pipeline->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $stage->delete());
        $this->assertMysqlConstraintViolation(1451, fn () => $company->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $contact->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $membership->delete());
        $this->assertMysqlConstraintViolation(1451, fn () => $organization->forceDelete());

        $pipeline = Pipeline::query()->findOrFail($pipeline->id);
        $company = Company::query()->findOrFail($company->id);
        $contact = Contact::query()->findOrFail($contact->id);

        $deal->delete();
        $pipeline->delete();
        $company->delete();
        $contact->delete();

        $this->assertSoftDeleted('deals', ['id' => $deal->id]);
        $this->assertSoftDeleted('pipelines', ['id' => $pipeline->id]);
        $this->assertSoftDeleted('companies', ['id' => $company->id]);
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
        $trashedDeal = Deal::withTrashed()->findOrFail($deal->id);

        $this->assertTrue(
            $trashedDeal->pipeline->is(Pipeline::withTrashed()->findOrFail($pipeline->id))
        );
        $this->assertTrue(
            $trashedDeal->company->is(Company::withTrashed()->findOrFail($company->id))
        );
        $this->assertTrue(
            $trashedDeal->contact->is(Contact::withTrashed()->findOrFail($contact->id))
        );
    }

    private function createTenant(): array
    {
        $user = User::factory()->create();
        $organization = $this->createActiveOrganizationFor($user);
        $membership = $organization->memberships()->firstOrFail();

        return [$organization, $membership];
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

    private function createPipeline(
        Organization $organization,
        OrganizationMembership $creator,
        bool $isDefault = false,
        ?string $name = null
    ): Pipeline {
        return $organization->pipelines()->create([
            'name' => $name ?? 'Pipeline '.Str::uuid(),
            'is_default' => $isDefault,
            'is_active' => true,
            'created_by_membership_id' => $creator->id,
        ]);
    }

    private function createStage(Pipeline $pipeline, array $overrides = []): PipelineStage
    {
        return $pipeline->stages()->create(array_merge([
            'name' => 'Stage '.Str::uuid(),
            'sort_order' => 1,
            'probability' => null,
            'is_won' => false,
            'is_lost' => false,
        ], $overrides));
    }

    private function createCompany(
        Organization $organization,
        OrganizationMembership $membership
    ): Company {
        return Company::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Company '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
    }

    private function createContact(
        Organization $organization,
        OrganizationMembership $membership
    ): Contact {
        return Contact::query()->create([
            'organization_id' => $organization->id,
            'full_name' => 'Contact '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
    }

    private function associate(
        Organization $organization,
        Contact $contact,
        Company $company
    ): void {
        DB::table('contact_companies')->insert([
            'organization_id' => $organization->id,
            'contact_id' => $contact->id,
            'company_id' => $company->id,
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createLead(
        Organization $organization,
        OrganizationMembership $membership
    ): Lead {
        return Lead::query()->create([
            'organization_id' => $organization->id,
            'full_name' => 'Lead '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'new',
        ]);
    }

    private function createTeam(
        Organization $organization,
        OrganizationMembership $membership
    ): Team {
        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Team '.Str::uuid(),
            'slug' => 'team-'.Str::uuid(),
            'status' => 'active',
            'created_by_membership_id' => $membership->id,
        ]);
        $team->memberships()->attach($membership->id);

        return $team;
    }

    private function createDeal(
        Organization $organization,
        Pipeline $pipeline,
        PipelineStage $stage,
        Company $company,
        Contact $contact,
        OrganizationMembership $owner,
        array $overrides = []
    ): Deal {
        return Deal::query()->create(array_merge([
            'organization_id' => $organization->id,
            'name' => 'Deal '.Str::uuid(),
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'company_id' => $company->id,
            'primary_contact_id' => $contact->id,
            'owner_membership_id' => $owner->id,
            'created_by_membership_id' => $owner->id,
            'priority' => 'medium',
            'amount' => '1000.0000',
            'currency' => 'USD',
            'expected_close_date' => now()->addMonth()->toDateString(),
        ], $overrides));
    }

    private function assertMysqlConstraintViolation(
        int $expectedErrorCode,
        callable $callback,
        ?string $expectedConstraint = null
    ): void {
        try {
            $callback();
            $this->fail("Expected MySQL constraint error {$expectedErrorCode}.");
        } catch (QueryException $exception) {
            $this->assertSame(
                $expectedErrorCode,
                $exception->errorInfo[1] ?? null,
                $exception->getMessage()
            );

            if ($expectedConstraint !== null) {
                $this->assertStringContainsString(
                    $expectedConstraint,
                    $exception->getMessage()
                );
            }
        }
    }
}
