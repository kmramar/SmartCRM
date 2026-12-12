<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeadDatabaseTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
        $this->assertTrue(Schema::hasTable('leads'));
    }

    public function test_lead_creation_and_tenant_relationships(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        $contact = $this->createContact($organization, $membership);
        $company = $this->createCompany($organization, $membership);

        $lead = $this->createLead($organization, $membership, $team, [
            'converted_contact_id' => $contact->id,
            'converted_company_id' => $company->id,
            'converted_at' => now(),
            'status' => 'converted',
        ]);

        $this->assertTrue($lead->organization->is($organization));
        $this->assertTrue($lead->team->is($team));
        $this->assertTrue($lead->ownerMembership->is($membership));
        $this->assertTrue($lead->creatorMembership->is($membership));
        $this->assertTrue($lead->convertedContact->is($contact));
        $this->assertTrue($lead->convertedCompany->is($company));
        $this->assertTrue($organization->leads->contains('id', $lead->id));
        $this->assertTrue($team->leads->contains('id', $lead->id));
        $this->assertTrue($membership->ownedLeads->contains('id', $lead->id));
        $this->assertTrue($membership->createdLeads->contains('id', $lead->id));
        $this->assertSame('Grace Hopper', $lead->full_name);
        $this->assertSame('converted', $lead->status);
        $this->assertNotNull($lead->converted_at);
    }

    public function test_organization_and_membership_relationship_creates_assign_tenant_keys(): void
    {
        [$organization, $membership] = $this->createTenant();

        $lead = $organization->leads()->create([
            'full_name' => 'Grace Hopper',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
        ]);

        $ownedLead = $membership->ownedLeads()->create([
            'full_name' => 'Katherine Johnson',
            'created_by_membership_id' => $membership->id,
        ]);

        $this->assertSame($organization->id, $lead->organization_id);
        $this->assertSame($organization->id, $ownedLead->organization_id);
        $this->assertSame('new', $lead->fresh()->status);
        $this->assertSame('new', $ownedLead->fresh()->status);
    }

    public function test_lead_queries_and_relationships_are_isolated_by_organization(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        [$otherOrganization, $otherMembership, $otherTeam] = $this->createTenant();
        $lead = $this->createLead($organization, $membership, $team);
        $otherLead = $this->createLead($otherOrganization, $otherMembership, $otherTeam);

        $this->assertTrue($organization->leads->contains('id', $lead->id));
        $this->assertFalse($organization->leads->contains('id', $otherLead->id));
        $this->assertTrue($team->leads->contains('id', $lead->id));
        $this->assertFalse($team->leads->contains('id', $otherLead->id));
        $this->assertFalse(
            $membership->ownedLeads->contains('id', $otherLead->id)
        );
    }

    public function test_composite_foreign_keys_reject_cross_organization_references(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        [$otherOrganization, $otherMembership, $otherTeam] = $this->createTenant();
        $otherContact = $this->createContact($otherOrganization, $otherMembership);
        $otherCompany = $this->createCompany($otherOrganization, $otherMembership);
        $outsideTeamMembership = $this->createMembership($organization);

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createLead(
            $organization,
            $otherMembership,
            null
        ));

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createLead(
            $organization,
            $membership,
            $otherTeam
        ));

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createLead(
            $organization,
            $outsideTeamMembership,
            $team
        ));

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createLead(
            $organization,
            $membership,
            null,
            [
                'converted_contact_id' => $otherContact->id,
                'converted_at' => now(),
                'status' => 'converted',
            ]
        ));

        $this->assertMysqlConstraintViolation(1452, fn () => $this->createLead(
            $organization,
            $membership,
            null,
            [
                'converted_company_id' => $otherCompany->id,
                'converted_at' => now(),
                'status' => 'converted',
            ]
        ));
    }

    public function test_required_fields_and_status_conversion_checks_are_enforced(): void
    {
        [$organization, $membership] = $this->createTenant();
        $company = $this->createCompany($organization, $membership);

        $this->assertMysqlConstraintViolation(1048, fn () => Lead::query()->create([
            'organization_id' => $organization->id,
            'full_name' => null,
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
        ]));

        $this->assertMysqlConstraintViolation(3819, fn () => $this->createLead(
            $organization,
            $membership,
            null,
            ['status' => 'pending']
        ));

        $this->assertMysqlConstraintViolation(3819, fn () => $this->createLead(
            $organization,
            $membership,
            null,
            ['status' => 'converted']
        ));

        $this->assertMysqlConstraintViolation(3819, fn () => $this->createLead(
            $organization,
            $membership,
            null,
            [
                'converted_company_id' => $company->id,
                'converted_at' => now(),
            ]
        ));
    }

    public function test_lead_foreign_keys_restrict_deletion_of_referenced_records(): void
    {
        [$organization, $membership, $team] = $this->createTenant();
        $contact = $this->createContact($organization, $membership);
        $company = $this->createCompany($organization, $membership);
        $lead = $this->createLead($organization, $membership, $team, [
            'converted_contact_id' => $contact->id,
            'converted_company_id' => $company->id,
            'converted_at' => now(),
            'status' => 'converted',
        ]);

        $this->assertMysqlConstraintViolation(1451, fn () => $membership->delete());
        $this->assertMysqlConstraintViolation(1451, fn () => $team->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $contact->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $company->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $organization->forceDelete());

        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
    }

    private function createTenant(): array
    {
        $organization = Organization::query()->create([
            'name' => 'Lead Test Organization',
            'slug' => 'lead-test-'.Str::uuid(),
            'status' => 'active',
        ]);
        $membership = $this->createMembership($organization);
        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Lead Sales Team',
            'slug' => 'lead-sales-'.Str::uuid(),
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

    private function createContact(
        Organization $organization,
        OrganizationMembership $membership
    ): Contact {
        return Contact::query()->create([
            'organization_id' => $organization->id,
            'full_name' => 'Ada Lovelace',
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
    }

    private function createCompany(
        Organization $organization,
        OrganizationMembership $membership
    ): Company {
        return Company::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Analytical Engines '.Str::uuid(),
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'status' => 'active',
        ]);
    }

    private function createLead(
        Organization $organization,
        OrganizationMembership $owner,
        ?Team $team,
        array $overrides = []
    ): Lead {
        return Lead::query()->create(array_merge([
            'organization_id' => $organization->id,
            'team_id' => $team?->id,
            'full_name' => 'Grace Hopper',
            'email' => 'grace-'.Str::uuid().'@example.test',
            'phone' => '+1-555-0101',
            'company_name' => 'Compiler Labs',
            'source' => 'Referral',
            'status' => 'new',
            'owner_membership_id' => $owner->id,
            'created_by_membership_id' => $owner->id,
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
