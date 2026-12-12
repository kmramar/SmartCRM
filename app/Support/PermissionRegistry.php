<?php

namespace App\Support;

/**
 * Central registry of every permission SmartCRM knows about.
 *
 * Permission codes are stable identifiers (`module.action`) and must
 * never be treated as user-editable labels. The registry is the single
 * source of truth used by the seeder, the default-role provisioner,
 * the Roles & Permissions UI, and authorization checks.
 */
class PermissionRegistry
{
    public const SCOPE_ORGANIZATION = 'organization';

    public const SCOPE_PLATFORM = 'platform';

    /**
     * Module key => [label, [action => description]] for organization permissions.
     */
    public static function organizationModules(): array
    {
        return [
            'dashboard' => [
                'label' => 'Dashboard',
                'actions' => [
                    'view' => 'View the dashboard and its metrics.',
                ],
            ],
            'leads' => [
                'label' => 'Leads',
                'actions' => [
                    'view' => 'View leads within the record scope.',
                    'create' => 'Create new leads.',
                    'edit' => 'Edit existing leads.',
                    'delete' => 'Delete leads.',
                    'assign' => 'Assign leads to other members or teams.',
                    'export' => 'Export lead data.',
                ],
            ],
            'contacts' => [
                'label' => 'Contacts',
                'actions' => [
                    'view' => 'View contacts within the record scope.',
                    'create' => 'Create new contacts.',
                    'edit' => 'Edit existing contacts.',
                    'delete' => 'Delete contacts.',
                    'assign' => 'Assign contacts to other members.',
                    'export' => 'Export contact data.',
                ],
            ],
            'companies' => [
                'label' => 'Companies',
                'actions' => [
                    'view' => 'View companies within the record scope.',
                    'create' => 'Create new companies.',
                    'edit' => 'Edit existing companies.',
                    'delete' => 'Delete companies.',
                    'assign' => 'Assign companies to other members.',
                    'export' => 'Export company data.',
                ],
            ],
            'deals' => [
                'label' => 'Deals',
                'actions' => [
                    'view' => 'View deals within the record scope.',
                    'create' => 'Create new deals.',
                    'edit' => 'Edit deals, including moving stages.',
                    'delete' => 'Delete deals.',
                    'assign' => 'Assign deals to other members or teams.',
                    'export' => 'Export deal data.',
                ],
            ],
            'pipelines' => [
                'label' => 'Pipelines',
                'actions' => [
                    'view' => 'View pipelines and stages.',
                    'manage' => 'Manage pipelines and stages.',
                ],
            ],
            'tasks' => [
                'label' => 'Tasks',
                'actions' => [
                    'view' => 'View tasks within the record scope.',
                    'create' => 'Create new tasks.',
                    'edit' => 'Edit tasks, complete and reopen them.',
                    'delete' => 'Delete tasks.',
                    'assign' => 'Assign tasks to other members or teams.',
                ],
            ],
            'activities' => [
                'label' => 'Activities',
                'actions' => [
                    'view' => 'View activities within the record scope.',
                    'create' => 'Create new activities.',
                    'edit' => 'Edit existing activities.',
                    'delete' => 'Delete activities.',
                    'assign' => 'Assign activities to other members.',
                ],
            ],
            'calendar' => [
                'label' => 'Calendar',
                'actions' => [
                    'view' => 'View the calendar.',
                ],
            ],
            'reports' => [
                'label' => 'Reports',
                'actions' => [
                    'view' => 'View organization reports.',
                    'export' => 'Export reports as CSV.',
                ],
            ],
            'teams' => [
                'label' => 'Teams',
                'actions' => [
                    'view' => 'View teams and their members.',
                    'manage' => 'Create teams and manage team membership.',
                ],
            ],
            'members' => [
                'label' => 'Members',
                'actions' => [
                    'view' => 'View organization members and invitations.',
                    'manage' => 'Invite, deactivate and remove members; assign roles.',
                ],
            ],
            'roles' => [
                'label' => 'Roles & Permissions',
                'actions' => [
                    'view' => 'View roles and permission assignments.',
                    'manage' => 'Create and edit roles and their permissions.',
                ],
            ],
            'organization' => [
                'label' => 'Organization Settings',
                'actions' => [
                    'settings.manage' => 'Change organization settings such as timezone and default currency.',
                ],
            ],
        ];
    }

    /**
     * Platform-scope permissions. These can never be attached to
     * organization roles (enforced by composite foreign keys).
     */
    public static function platformPermissions(): array
    {
        return [
            'platform.admin.access' => 'Access the platform administration area.',
            'platform.organizations.manage' => 'Manage organization lifecycle across all tenants.',
            'platform.users.manage' => 'Manage platform users and platform role assignments.',
            'platform.settings.manage' => 'Manage platform-level settings.',
            'platform.audit.view' => 'View the platform audit log.',
        ];
    }

    /**
     * Flat list of organization permission codes.
     *
     * @return list<string>
     */
    public static function organizationCodes(): array
    {
        $codes = [];

        foreach (self::organizationModules() as $module => $definition) {
            foreach (array_keys($definition['actions']) as $action) {
                $codes[] = "{$module}.{$action}";
            }
        }

        return $codes;
    }

    /**
     * All permission definitions for seeding: code => [scope, description].
     */
    public static function definitions(): array
    {
        $definitions = [];

        foreach (self::organizationModules() as $module => $definition) {
            foreach ($definition['actions'] as $action => $description) {
                $definitions["{$module}.{$action}"] = [
                    'scope' => self::SCOPE_ORGANIZATION,
                    'description' => "{$definition['label']}: {$description}",
                ];
            }
        }

        foreach (self::platformPermissions() as $code => $description) {
            $definitions[$code] = [
                'scope' => self::SCOPE_PLATFORM,
                'description' => $description,
            ];
        }

        return $definitions;
    }

    public static function isOrganizationCode(string $code): bool
    {
        return in_array($code, self::organizationCodes(), true);
    }

    public static function isPlatformCode(string $code): bool
    {
        return array_key_exists($code, self::platformPermissions());
    }

    /**
     * Canonical record scopes, weakest to strongest.
     */
    public static function recordScopes(): array
    {
        return [
            'own' => 'Own records only',
            'team' => 'Team records',
            'organization' => 'All organization records',
        ];
    }

    public static function scopeRank(?string $scope): int
    {
        return match ($scope) {
            'organization' => 3,
            'team' => 2,
            'own' => 1,
            default => 0,
        };
    }
}
