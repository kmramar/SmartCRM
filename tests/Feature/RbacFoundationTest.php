<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\PlatformUserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\DefaultRoleProvisioner;
use App\Support\PermissionRegistry;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RbacFoundationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rbac_tables_exist(): void
    {
        $expected = [
            'permissions',
            'roles',
            'role_permissions',
            'membership_roles',
            'platform_roles',
            'platform_role_permissions',
            'platform_user_roles',
            'platform_audit_logs',
        ];

        foreach ($expected as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Missing RBAC table: {$table}"
            );
        }
    }

    public function test_platform_user_role_model_exists_and_is_pivot(): void
    {
        $this->assertTrue(class_exists(PlatformUserRole::class));
        $this->assertSame('platform_user_roles', (new PlatformUserRole)->getTable());
    }

    public function test_rbac_seeder_is_idempotent_and_creates_default_roles(): void
    {
        $user = User::factory()->create();
        $organization = Organization::query()->create([
            'name' => 'Test Organization',
            'slug' => 'test-organization',
            'status' => 'active',
        ]);
        $membership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);

        $this->assertCount(3, Role::query()->where('organization_id', $organization->id)->get());
        $this->assertTrue(
            Role::query()->where('organization_id', $organization->id)
                ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)->exists(),
            'Organization Admin role missing'
        );
        $this->assertTrue(
            Role::query()->where('organization_id', $organization->id)
                ->where('slug', DefaultRoleProvisioner::MANAGER_SLUG)->exists(),
            'Manager role missing'
        );
        $this->assertTrue(
            Role::query()->where('organization_id', $organization->id)
                ->where('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG)->exists(),
            'Team Member role missing'
        );

        foreach (PermissionRegistry::organizationCodes() as $code) {
            $this->assertTrue(
                Permission::query()->where('code', $code)->where('scope', 'organization')->exists(),
                "Missing organization permission: {$code}"
            );
        }

        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);
        $this->assertCount(3, Role::query()->where('organization_id', $organization->id)->get());

        $permissionCount = Permission::query()->count();
        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);
        $this->assertSame($permissionCount, Permission::query()->count());

        $adminRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
            ->firstOrFail();
        $this->assertTrue(
            $membership->fresh()->roles->contains($adminRole),
            'Earliest active membership should hold Organization Admin role'
        );
    }

    public function test_rbac_seeder_preserves_existing_membership_role_assignments(): void
    {
        $user = User::factory()->create();
        $organization = Organization::query()->create([
            'name' => 'Test Organization',
            'slug' => 'test-organization-preserve',
            'status' => 'active',
        ]);
        $membership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);

        $adminRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
            ->firstOrFail();

        $customRole = Role::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Custom Role',
            'slug' => 'custom-role-preserve',
            'is_system' => false,
            'record_scope' => 'own',
        ]);
        $membership->roles()->syncWithoutDetaching([
            $customRole->id => ['organization_id' => $organization->id],
        ]);

        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);

        $membership->refresh();
        $this->assertTrue(
            $membership->roles->contains($customRole),
            'Pre-existing custom role assignment was removed by seeder'
        );
        $this->assertTrue(
            $membership->roles->contains($adminRole),
            'Admin role assignment was lost on re-seed'
        );
    }

    public function test_platform_super_admin_role_exists_unassigned(): void
    {
        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);

        $superAdmin = PlatformRole::query()
            ->where('slug', PlatformRole::SUPER_ADMIN_SLUG)
            ->firstOrFail();

        $this->assertTrue((bool) $superAdmin->is_system);
        $this->assertCount(0, $superAdmin->users);

        $this->assertFalse(
            PlatformRole::query()
                ->where('slug', PlatformRole::SUPER_ADMIN_SLUG)
                ->whereHas('users')
                ->exists()
        );
    }

    public function test_platform_roles_are_separate_from_organization_roles(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Test Organization',
            'slug' => 'test-organization-separate',
            'status' => 'active',
        ]);
        $this->artisan('db:seed', ['--class' => RbacSeeder::class])->assertExitCode(0);

        $this->assertFalse(
            $organization->roles()->where('slug', PlatformRole::SUPER_ADMIN_SLUG)->exists()
        );

        $platformPerm = Permission::query()
            ->where('scope', 'platform')
            ->first();
        $this->assertNotNull($platformPerm);
        $this->assertSame('platform', $platformPerm->scope);
    }

    public function test_user_platform_roles_relationship_uses_pivot_model(): void
    {
        $user = User::factory()->create();
        $platformRole = PlatformRole::query()->create([
            'name' => 'Test Platform Role',
            'slug' => 'test-platform-role',
            'is_system' => false,
        ]);

        $user->platformRoles()->attach($platformRole->id, [
            'granted_by_user_id' => $user->id,
        ]);

        $this->assertTrue(
            $user->platformRoles->contains($platformRole),
            'User-platform role relationship failed'
        );

        $pivot = PlatformUserRole::query()->where('user_id', $user->id)
            ->where('role_id', $platformRole->id)
            ->first();

        $this->assertNotNull($pivot);
        $this->assertSame($user->id, $pivot->granted_by_user_id);
    }
}
