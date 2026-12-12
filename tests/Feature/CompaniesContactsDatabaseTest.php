<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class CompaniesContactsDatabaseTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
        $this->assertTrue(Schema::hasTable('companies'));
        $this->assertTrue(Schema::hasTable('contacts'));
        $this->assertTrue(Schema::hasTable('contact_companies'));
    }

    public function test_company_and_contact_relationships_are_tenant_scoped(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        $company = $this->createCompany($organization, $membership, $team);
        $secondCompany = $this->createCompany($organization, $membership, $team);
        $contact = $this->createContact($organization, $membership, $team);

        $contact->syncCompanyAssociations([
            [
                'company_id' => $company->id,
                'relationship_title' => 'Primary workplace',
                'is_primary' => true,
            ],
            [
                'company_id' => $secondCompany->id,
                'relationship_title' => 'Advisor',
                'is_primary' => false,
            ],
        ]);

        $this->assertTrue($organization->companies->contains('id', $company->id));
        $this->assertTrue($organization->contacts->contains('id', $contact->id));
        $this->assertTrue($team->companies->contains('id', $company->id));
        $this->assertTrue($team->contacts->contains('id', $contact->id));
        $this->assertTrue($membership->ownedCompanies->contains('id', $company->id));
        $this->assertTrue($membership->createdContacts->contains('id', $contact->id));
        $this->assertTrue($company->ownerMembership->is($membership));
        $this->assertTrue($contact->creatorMembership->is($membership));
        $this->assertTrue($company->contacts->contains('id', $contact->id));
        $this->assertTrue($contact->companies->contains('id', $secondCompany->id));
        $this->assertTrue(
            $contact->companyAssociations
                ->where('is_primary', true)
                ->sole()
                ->company
                ->is($company)
        );
        $this->assertSame('Ada Lovelace', $contact->full_name);
        $this->assertArrayHasKey('city', $company->address);
        $this->assertInstanceOf(ContactCompany::class, $contact->companies->first()->pivot);
    }

    public function test_team_and_membership_relationship_creates_inherit_tenant_scope(): void
    {
        [$organization, $membership, $team] = $this->createTenant();

        $company = $team->companies()->create([
            'name' => 'Team relationship company',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
        $contact = $team->contacts()->create([
            'full_name' => 'Team relationship contact',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'new',
        ]);
        $ownedCompany = $membership->ownedCompanies()->create([
            'name' => 'Membership relationship company',
            'created_by_membership_id' => $membership->id,
            'status' => 'prospect',
        ]);
        $ownedContact = $membership->ownedContacts()->create([
            'full_name' => 'Membership relationship contact',
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);

        foreach ([$company, $contact, $ownedCompany, $ownedContact] as $entity) {
            $this->assertSame($organization->id, $entity->organization_id);
            $this->assertSame($membership->id, $entity->owner_membership_id);
        }

        $this->assertSame($team->id, $company->team_id);
        $this->assertSame($team->id, $contact->team_id);
    }

    public function test_contact_company_sync_requires_exactly_one_primary_and_switches_it_transactionally(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        $company = $this->createCompany($organization, $membership, $team);
        $secondCompany = $this->createCompany($organization, $membership, $team);
        $contact = $this->createContact($organization, $membership, $team);

        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'is_primary' => true],
            ['company_id' => $secondCompany->id, 'is_primary' => false],
        ]);

        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'is_primary' => false],
            ['company_id' => $secondCompany->id, 'is_primary' => true],
        ]);

        $this->assertTrue(
            $contact->fresh()->companyAssociations
                ->where('is_primary', true)
                ->sole()
                ->company
                ->is($secondCompany)
        );

        try {
            $contact->syncCompanyAssociations([
                ['company_id' => $company->id, 'is_primary' => false],
                ['company_id' => $secondCompany->id, 'is_primary' => false],
            ]);
            $this->fail('A non-empty contact-company set requires one primary company.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('exactly one primary', $exception->getMessage());
        }

        $this->assertTrue(
            $contact->fresh()->companyAssociations
                ->where('is_primary', true)
                ->sole()
                ->company
                ->is($secondCompany)
        );
    }

    public function test_database_unique_key_allows_at_most_one_primary_company_per_contact(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        $contact = $this->createContact($organization, $membership, $team);
        $company = $this->createCompany($organization, $membership, $team);
        $secondCompany = $this->createCompany($organization, $membership, $team);

        DB::table('contact_companies')->insert([
            'organization_id' => $organization->id,
            'contact_id' => $contact->id,
            'company_id' => $company->id,
            'is_primary' => true,
        ]);

        $this->assertMysqlConstraintViolation(1062, fn () => DB::table('contact_companies')->insert([
            'organization_id' => $organization->id,
            'contact_id' => $contact->id,
            'company_id' => $secondCompany->id,
            'is_primary' => true,
        ]));
    }

    public function test_composite_foreign_keys_reject_cross_organization_ownership_and_associations(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        [$otherOrganization, $otherMembership, $otherTeam] = $this->createTenant();

        $contact = $this->createContact($organization, $membership, $team);
        $company = $this->createCompany($otherOrganization, $otherMembership, $otherTeam);
        $nonTeamMember = $this->createMembership($organization);

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createCompany(
            $organization,
            $otherMembership,
            null
        ));

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createCompany(
            $organization,
            $nonTeamMember,
            $team
        ));

        $this->assertMysqlConstraintViolation(1452, fn () => DB::table('contact_companies')->insert([
            'organization_id' => $organization->id,
            'contact_id' => $contact->id,
            'company_id' => $company->id,
            'is_primary' => true,
        ]));
    }

    public function test_company_and_contact_status_checks_reject_unapproved_values(): void
    {
        [$organization, $membership, $team] = $this->createTenant();

        $this->assertMysqlConstraintViolation(3819, fn () => $this->createCompany(
            $organization,
            $membership,
            $team,
            ['status' => 'suspended']
        ));

        $this->assertMysqlConstraintViolation(3819, fn () => $this->createContact(
            $organization,
            $membership,
            $team,
            ['status' => 'prospect']
        ));
    }

    public function test_contact_company_foreign_keys_restrict_parent_deletion(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        $company = $this->createCompany($organization, $membership, $team);
        $contact = $this->createContact($organization, $membership, $team);

        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'is_primary' => true],
        ]);

        $this->assertMysqlConstraintViolation(1451, fn () => $company->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $contact->forceDelete());
    }

    private function createTenant(): array
    {
        $organization = Organization::query()->create([
            'name' => 'Companies Test Organization',
            'slug' => 'companies-test-'.Str::uuid(),
            'status' => 'active',
        ]);
        $membership = $this->createMembership($organization);
        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Customer Team',
            'slug' => 'customer-'.Str::uuid(),
            'status' => 'active',
            'manager_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
        ]);
        $team->memberships()->attach($membership->id);

        return [$organization, $membership, $team];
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

    private function createCompany(
        Organization $organization,
        OrganizationMembership $membership,
        ?Team $team,
        array $overrides = []
    ): Company {
        return Company::query()->create(array_merge([
            'organization_id' => $organization->id,
            'team_id' => $team?->id,
            'name' => 'Analytical Engines '.Str::uuid(),
            'website' => 'https://example.test',
            'industry' => 'Technology',
            'phone' => '+1-555-0100',
            'email' => null,
            'address' => ['city' => 'London'],
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ], $overrides));
    }

    private function createContact(
        Organization $organization,
        OrganizationMembership $membership,
        ?Team $team,
        array $overrides = []
    ): Contact {
        return Contact::query()->create(array_merge([
            'organization_id' => $organization->id,
            'team_id' => $team?->id,
            'full_name' => 'Ada Lovelace',
            'email' => 'ada-'.Str::uuid().'@example.test',
            'phone' => '+1-555-0101',
            'job_title' => 'Analyst',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ], $overrides));
    }

    private function assertMysqlConstraintViolation(int $expectedErrorCode, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected MySQL constraint error {$expectedErrorCode}.");
        } catch (QueryException $exception) {
            $this->assertSame(
                $expectedErrorCode,
                $exception->errorInfo[1] ?? null,
                $exception->getMessage()
            );
        }
    }
}
