<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\Role;
use App\Services\DefaultRoleProvisioner;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the permission registry, the platform Super Admin role, and
 * backfills default organization roles for existing organizations.
 * Idempotent: safe to run repeatedly.
 *
 * Backfill rule: the earliest active membership of each organization
 * receives Organization Admin; every other active membership without
 * any role receives Team Member. Memberships that already have roles
 * are left untouched.
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermissions();
        $this->seedPlatformRoles();
        $this->backfillOrganizations();
    }

    private function seedPermissions(): void
    {
        foreach (PermissionRegistry::definitions() as $code => $definition) {
            Permission::query()->updateOrCreate(
                ['code' => $code],
                [
                    'scope' => $definition['scope'],
                    'description' => $definition['description'],
                ]
            );
        }
    }

    private function seedPlatformRoles(): void
    {
        $role = PlatformRole::query()->firstOrCreate(
            ['slug' => PlatformRole::SUPER_ADMIN_SLUG],
            ['name' => 'Super Admin', 'is_system' => true]
        );

        $platformIds = Permission::query()
            ->where('scope', PermissionRegistry::SCOPE_PLATFORM)
            ->pluck('id', 'code');

        $sync = [];
        foreach (array_keys(PermissionRegistry::platformPermissions()) as $code) {
            if (isset($platformIds[$code])) {
                $sync[$platformIds[$code]] = [
                    'permission_scope' => PermissionRegistry::SCOPE_PLATFORM,
                ];
            }
        }

        $role->permissions()->sync($sync);
    }

    private function backfillOrganizations(): void
    {
        $provisioner = app(DefaultRoleProvisioner::class);

        Organization::query()
            ->whereNull('deleted_at')
            ->chunkById(100, function ($organizations) use ($provisioner): void {
                foreach ($organizations as $organization) {
                    $earliestActive = OrganizationMembership::query()
                        ->where('organization_id', $organization->getKey())
                        ->where('status', 'active')
                        ->orderBy('id')
                        ->first();

                    $provisioner->provision($organization, $earliestActive);

                    $adminRoleId = Role::query()
                        ->where('organization_id', $organization->getKey())
                        ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
                        ->value('id');
                    $teamMemberRoleId = Role::query()
                        ->where('organization_id', $organization->getKey())
                        ->where('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG)
                        ->value('id');

                    OrganizationMembership::query()
                        ->where('organization_id', $organization->getKey())
                        ->where('status', 'active')
                        ->withCount('roles')
                        ->get()
                        ->each(function (OrganizationMembership $membership) use ($organization, $adminRoleId, $teamMemberRoleId, $earliestActive): void {
                            if ($membership->roles_count > 0) {
                                return;
                            }

                            $roleId = $earliestActive !== null
                                && (int) $membership->getKey() === (int) $earliestActive->getKey()
                                ? $adminRoleId
                                : $teamMemberRoleId;

                            if ($roleId !== null) {
                                DB::table('membership_roles')->insertOrIgnore([
                                    'organization_id' => $organization->getKey(),
                                    'organization_membership_id' => $membership->getKey(),
                                    'role_id' => $roleId,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        });
                }
            });
    }
}
