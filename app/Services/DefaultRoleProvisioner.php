<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Provisions the three system roles (Organization Admin, Manager,
 * Team Member) for an organization, idempotently. Called when an
 * organization is created, by the RBAC seeder backfill for existing
 * organizations, and by the test organization-context helper.
 */
class DefaultRoleProvisioner
{
    public const ADMIN_SLUG = 'organization-admin';

    public const MANAGER_SLUG = 'manager';

    public const TEAM_MEMBER_SLUG = 'team-member';

    /**
     * Default role definitions: slug => [name, record_scope, permissions].
     */
    public static function definitions(): array
    {
        $all = PermissionRegistry::organizationCodes();

        $crud = fn (string $module, array $actions): array => array_map(
            fn (string $action): string => "{$module}.{$action}",
            $actions
        );

        return [
            self::ADMIN_SLUG => [
                'name' => 'Organization Admin',
                'record_scope' => 'organization',
                'description' => 'Full organization administration, including settings, members, roles and all CRM modules.',
                'permissions' => $all,
            ],
            self::MANAGER_SLUG => [
                'name' => 'Manager',
                'record_scope' => 'team',
                'description' => 'Manages team work and permitted CRM modules for their teams.',
                'permissions' => array_values(array_unique(array_merge(
                    ['dashboard.view', 'calendar.view', 'pipelines.view', 'reports.view', 'reports.export', 'teams.view', 'members.view'],
                    $crud('leads', ['view', 'create', 'edit', 'assign', 'export']),
                    $crud('contacts', ['view', 'create', 'edit', 'assign', 'export']),
                    $crud('companies', ['view', 'create', 'edit', 'assign', 'export']),
                    $crud('deals', ['view', 'create', 'edit', 'assign', 'export']),
                    $crud('tasks', ['view', 'create', 'edit', 'delete', 'assign']),
                    $crud('activities', ['view', 'create', 'edit', 'delete', 'assign']),
                ))),
            ],
            self::TEAM_MEMBER_SLUG => [
                'name' => 'Team Member',
                'record_scope' => 'own',
                'description' => 'Works with their own records in permitted modules.',
                'permissions' => array_values(array_unique(array_merge(
                    ['dashboard.view', 'calendar.view', 'pipelines.view', 'reports.view'],
                    $crud('leads', ['view', 'create', 'edit']),
                    $crud('contacts', ['view', 'create', 'edit']),
                    $crud('companies', ['view', 'create', 'edit']),
                    $crud('deals', ['view', 'create', 'edit']),
                    $crud('tasks', ['view', 'create', 'edit']),
                    $crud('activities', ['view', 'create', 'edit']),
                ))),
            ],
        ];
    }

    /**
     * Create (or refresh) the system roles for an organization and
     * optionally assign Organization Admin to the given membership.
     * Safe to run repeatedly: roles and assignments are upserted.
     */
    public function provision(Organization $organization, ?OrganizationMembership $adminMembership = null): array
    {
        $roles = DB::transaction(function () use ($organization): array {
            $permissionIds = Permission::query()
                ->where('scope', PermissionRegistry::SCOPE_ORGANIZATION)
                ->pluck('id', 'code');

            $roles = [];

            foreach (self::definitions() as $slug => $definition) {
                $role = Role::query()->firstOrCreate(
                    [
                        'organization_id' => $organization->getKey(),
                        'slug' => $slug,
                    ],
                    [
                        'name' => $definition['name'],
                        'is_system' => true,
                        'record_scope' => $definition['record_scope'],
                        'description' => $definition['description'],
                    ]
                );

                // System roles are protected from edits in the UI, so
                // re-syncing their canonical permissions is idempotent.
                $sync = [];
                foreach ($definition['permissions'] as $code) {
                    if (isset($permissionIds[$code])) {
                        $sync[$permissionIds[$code]] = [
                            'organization_id' => $organization->getKey(),
                            'permission_scope' => PermissionRegistry::SCOPE_ORGANIZATION,
                        ];
                    }
                }

                $role->permissions()->sync($sync);
                $roles[$slug] = $role;
            }

            return $roles;
        });

        if ($adminMembership instanceof OrganizationMembership
            && (int) $adminMembership->organization_id === (int) $organization->getKey()) {
            DB::table('membership_roles')->insertOrIgnore([
                'organization_id' => $organization->getKey(),
                'organization_membership_id' => $adminMembership->getKey(),
                'role_id' => $roles[self::ADMIN_SLUG]->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $roles;
    }

    public static function adminRole(Organization $organization): ?Role
    {
        return Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', self::ADMIN_SLUG)
            ->first();
    }

    public static function teamMemberRole(Organization $organization): ?Role
    {
        return Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', self::TEAM_MEMBER_SLUG)
            ->first();
    }
}
