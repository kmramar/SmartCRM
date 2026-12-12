<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use InvalidArgumentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeamDatabaseTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3307', (string) config('database.connections.mysql.port'));
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
        $this->assertTrue(Schema::hasTable('teams'));
        $this->assertTrue(Schema::hasTable('team_memberships'));
    }

    public function test_team_and_membership_relationships_are_tenant_scoped(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        $team = $this->createTeam($organization, $membership);

        TeamMembership::query()->create([
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $membership->id,
            'joined_at' => now(),
        ]);

        $this->assertTrue($organization->teams->sole()->is($team));
        $this->assertTrue($organization->teamMemberships->sole()->team->is($team));
        $this->assertTrue($team->managerMembership->is($membership));
        $this->assertTrue($team->creatorMembership->is($membership));
        $this->assertTrue($team->memberships->sole()->is($membership));
        $this->assertTrue($membership->createdTeams->sole()->is($team));
        $this->assertTrue($membership->managedTeams->sole()->is($team));
        $this->assertTrue($membership->teams->sole()->is($team));
        $this->assertSame(
            $organization->id,
            $team->teamMemberships->sole()->organization_id
        );
        $this->assertInstanceOf(TeamMembership::class, $team->memberships->sole()->pivot);
    }

    public function test_team_slug_remains_unique_after_soft_deletion(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        $slug = 'retained-'.Str::uuid();
        $team = $this->createTeam($organization, $membership, ['slug' => $slug]);
        $team->delete();

        $this->assertSoftDeleted('teams', ['id' => $team->id]);

        $this->assertMysqlConstraintViolation(1062, fn () => $this->createTeam(
            $organization,
            $membership,
            ['slug' => $slug]
        ));
    }

    public function test_team_status_check_only_allows_active_or_inactive(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();

        $this->assertMysqlConstraintViolation(3819, function () use ($organization, $membership): void {
            $this->createTeam($organization, $membership, ['status' => 'suspended']);
        });
    }

    public function test_team_membership_composite_key_prevents_duplicates(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        $team = $this->createTeam($organization, $membership);

        $attributes = [
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $membership->id,
            'joined_at' => now(),
        ];

        TeamMembership::query()->create($attributes);

        $this->assertMysqlConstraintViolation(
            1062,
            fn () => TeamMembership::query()->create($attributes)
        );
    }

    public function test_composite_foreign_keys_reject_cross_organization_memberships(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        [$otherOrganization, $otherMembership] = $this->createOrganizationMembership();
        $team = $this->createTeam($organization, $membership);

        $this->assertMysqlConstraintViolation(1452, fn () => DB::table('team_memberships')->insert([
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $otherMembership->id,
            'joined_at' => now(),
        ]));

        $this->assertMysqlConstraintViolation(1452, fn () => DB::table('team_memberships')->insert([
            'organization_id' => $otherOrganization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $otherMembership->id,
            'joined_at' => now(),
        ]));
    }

    public function test_relationship_writes_populate_tenant_and_joined_at_and_reject_cross_tenant_links(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        [$otherOrganization, $otherMembership] = $this->createOrganizationMembership();
        $team = $this->createTeam($organization, $membership);
        $sameOrganizationMembership = $this->createMembership($organization);
        $organizationMembership = $this->createMembership($organization);

        $teamLink = $team->teamMemberships()->create([
            'organization_membership_id' => $membership->id,
        ]);
        $membershipLink = $this->createMembership($organization)
            ->teamMemberships()
            ->create(['team_id' => $team->id]);
        $organizationLink = $organization->teamMemberships()->create([
            'team_id' => $team->id,
            'organization_membership_id' => $organizationMembership->id,
        ]);
        $team->memberships()->attach($sameOrganizationMembership->id);

        $createdByTeam = TeamMembership::query()
            ->where('team_id', $team->id)
            ->where('organization_membership_id', $membership->id)
            ->firstOrFail();
        $createdByMembership = TeamMembership::query()
            ->where('team_id', $team->id)
            ->where('organization_membership_id', $membershipLink->organization_membership_id)
            ->firstOrFail();
        $createdByBelongsToMany = TeamMembership::query()
            ->where('team_id', $team->id)
            ->where('organization_membership_id', $sameOrganizationMembership->id)
            ->firstOrFail();

        foreach ([
            $teamLink,
            $membershipLink,
            $organizationLink,
            $createdByTeam,
            $createdByMembership,
            $createdByBelongsToMany,
        ] as $link) {
            $this->assertSame($organization->id, $link->organization_id);
            $this->assertNotNull($link->joined_at);
        }

        $this->assertTenantMismatchRejected(
            fn () => $team->memberships()->attach($otherMembership->id)
        );
        $this->assertTenantMismatchRejected(
            fn () => $this->createMembership($otherOrganization)
                ->teamMemberships()
                ->create(['team_id' => $team->id])
        );
        $this->assertTenantMismatchRejected(fn () => $otherOrganization->teamMemberships()->create([
            'team_id' => $team->id,
            'organization_membership_id' => $otherMembership->id,
        ]));
    }

    public function test_organization_membership_belongs_to_many_write_sets_tenant_and_joined_at(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        $team = $this->createTeam($organization, $membership);

        $membership->teams()->attach($team->id);

        $link = TeamMembership::query()
            ->where('organization_id', $organization->id)
            ->where('team_id', $team->id)
            ->where('organization_membership_id', $membership->id)
            ->firstOrFail();

        $this->assertSame($organization->id, $link->organization_id);
        $this->assertNotNull($link->joined_at);
    }

    public function test_team_and_organization_membership_deletes_are_restricted(): void
    {
        [$organization, $membership] = $this->createOrganizationMembership();
        $member = $this->createMembership($organization);
        $team = $this->createTeam($organization, $membership);

        TeamMembership::query()->create([
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $member->id,
            'joined_at' => now(),
        ]);

        $this->assertMysqlConstraintViolation(1451, fn () => $team->forceDelete());
        $this->assertMysqlConstraintViolation(1451, fn () => $member->delete());
    }

    private function createOrganizationMembership(): array
    {
        $organization = Organization::query()->create([
            'name' => 'Team Test Organization',
            'slug' => 'team-test-'.Str::uuid(),
            'status' => 'active',
        ]);

        $membership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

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

    private function createTeam(
        Organization $organization,
        OrganizationMembership $creator,
        array $overrides = []
    ): Team {
        return Team::query()->create(array_merge([
            'organization_id' => $organization->id,
            'name' => 'Sales Team',
            'slug' => 'sales-'.Str::uuid(),
            'description' => null,
            'manager_membership_id' => $creator->id,
            'created_by_membership_id' => $creator->id,
        ], $overrides));
    }

    private function assertMysqlConstraintViolation(int $expectedErrorCode, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected MySQL constraint error {$expectedErrorCode}.");
        } catch (QueryException $exception) {
            $actualErrorCode = $exception->errorInfo[1] ?? null;

            $this->assertSame(
                $expectedErrorCode,
                $actualErrorCode,
                $exception->getMessage()
            );
        }
    }

    private function assertTenantMismatchRejected(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Cross-tenant team membership should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('organization', $exception->getMessage());
        }
    }
}
