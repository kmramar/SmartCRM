<?php

namespace App\Services;

use App\Models\OrganizationMembership;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\Role;
use App\Models\TeamMembership;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Centralized organization authorization.
 *
 * Effective permissions come from the membership's assigned roles.
 * Legacy compatibility: memberships created before RBAC in
 * organizations that have no roles at all keep full organization
 * access until the organization is provisioned (the seeder backfills
 * every existing organization). Once an organization has roles,
 * unassigned memberships intentionally have no permissions.
 *
 * Resolved contexts are memoized for the current request only, so a
 * workspace switch can never leak the previous workspace's grants.
 * Mutating service methods also clear the memoized entry.
 */
class AuthorizationService
{
    /** @var array<string, array> */
    private array $memoized = [];

    private function cacheKey(OrganizationMembership $membership): string
    {
        return (int) $membership->organization_id.':'.(int) $membership->getKey();
    }

    public function forget(OrganizationMembership $membership): void
    {
        unset($this->memoized[$this->cacheKey($membership)]);
    }

    public function forgetOrganization(int $organizationId): void
    {
        foreach (array_keys($this->memoized) as $key) {
            if (str_starts_with($key, $organizationId.':')) {
                unset($this->memoized[$key]);
            }
        }
    }

    /**
     * @return array{permissions: list<string>, roles: list<array{id:int,name:string,slug:string,recordScope:string,isSystem:bool}>, recordScope: string, legacy: bool}
     */
    public function contextFor(OrganizationMembership $membership): array
    {
        $key = $this->cacheKey($membership);

        if (isset($this->memoized[$key])) {
            return $this->memoized[$key];
        }

        $roles = $membership->roles()
            ->with('permissions:id,code,scope')
            ->get();

        $organizationHasRoles = Role::query()
            ->where('organization_id', $membership->organization_id)
            ->exists();

        if ($roles->isEmpty() && ! $organizationHasRoles) {
            return $this->memoized[$key] = [
                'permissions' => PermissionRegistry::organizationCodes(),
                'roles' => [],
                'recordScope' => 'organization',
                'legacy' => true,
            ];
        }

        $permissions = [];
        $recordScope = 'none';
        $rolePayload = [];

        foreach ($roles as $role) {
            foreach ($role->permissions as $permission) {
                if ($permission->scope === PermissionRegistry::SCOPE_ORGANIZATION) {
                    $permissions[$permission->code] = true;
                }
            }

            if (PermissionRegistry::scopeRank($role->record_scope) > PermissionRegistry::scopeRank($recordScope)) {
                $recordScope = $role->record_scope;
            }

            $rolePayload[] = [
                'id' => (int) $role->getKey(),
                'name' => $role->name,
                'slug' => $role->slug,
                'recordScope' => $role->record_scope,
                'isSystem' => (bool) $role->is_system,
            ];
        }

        if ($roles->isEmpty()) {
            $recordScope = 'none';
        }

        return $this->memoized[$key] = [
            'permissions' => array_keys($permissions),
            'roles' => $rolePayload,
            'recordScope' => $recordScope,
            'legacy' => false,
        ];
    }

    /**
     * @return list<string>
     */
    public function permissionsFor(OrganizationMembership $membership): array
    {
        return $this->contextFor($membership)['permissions'];
    }

    public function can(OrganizationMembership $membership, string $permission): bool
    {
        return in_array($permission, $this->permissionsFor($membership), true);
    }

    public function recordScopeFor(OrganizationMembership $membership): string
    {
        return $this->contextFor($membership)['recordScope'];
    }

    /**
     * Whether the membership may be granted the given permission codes.
     * A member can never delegate a permission they do not hold.
     *
     * @param  list<string>  $codes
     */
    public function canGrant(OrganizationMembership $actor, array $codes): bool
    {
        $owned = array_flip($this->permissionsFor($actor));

        foreach ($codes as $code) {
            if (! isset($owned[$code])) {
                return false;
            }
        }

        return true;
    }

    public function canAssignRole(OrganizationMembership $actor, Role $role): bool
    {
        if ((int) $role->organization_id !== (int) $actor->organization_id) {
            return false;
        }

        return $this->canGrant($actor, $role->permissionCodes());
    }

    /**
     * Team ids (in the membership's organization) the membership belongs to.
     *
     * @return list<int>
     */
    public function teamIdsFor(OrganizationMembership $membership): array
    {
        // Join directly instead of whereHas('team'): TeamMembership::team()
        // constrains on the parent instance's organization_id, which is
        // null on a query prototype and would never match.
        return TeamMembership::query()
            ->where('team_memberships.organization_id', $membership->organization_id)
            ->where('team_memberships.organization_membership_id', $membership->getKey())
            ->join('teams', function ($join): void {
                $join->on('teams.id', '=', 'team_memberships.team_id')
                    ->whereColumn('teams.organization_id', 'team_memberships.organization_id');
            })
            ->where('teams.status', 'active')
            ->whereNull('teams.deleted_at')
            ->pluck('team_memberships.team_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Membership ids sharing a team with the given membership (including self).
     *
     * @return list<int>
     */
    public function teamMemberIdsFor(OrganizationMembership $membership): array
    {
        $teamIds = $this->teamIdsFor($membership);

        if ($teamIds === []) {
            return [(int) $membership->getKey()];
        }

        $ids = TeamMembership::query()
            ->where('organization_id', $membership->organization_id)
            ->whereIn('team_id', $teamIds)
            ->pluck('organization_membership_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $ids[] = (int) $membership->getKey();

        return array_values(array_unique($ids));
    }

    public function canAccessRecord(
        OrganizationMembership $membership,
        ?int $ownerMembershipId,
        ?int $teamId,
        ?int $creatorMembershipId = null
    ): bool {
        return match ($this->recordScopeFor($membership)) {
            'organization' => true,
            'team' => $ownerMembershipId !== null && in_array($ownerMembershipId, $this->teamMemberIdsFor($membership), true)
                || ($teamId !== null && in_array($teamId, $this->teamIdsFor($membership), true))
                || ($creatorMembershipId !== null && (int) $creatorMembershipId === (int) $membership->getKey()),
            'own' => (int) ($ownerMembershipId ?? 0) === (int) $membership->getKey()
                || ($creatorMembershipId !== null && (int) $creatorMembershipId === (int) $membership->getKey()),
            default => false,
        };
    }

    /**
     * Constrain a tenant query to the membership's record scope.
     * $ownerColumn is `owner_membership_id` for owned records and
     * `assigned_membership_id` for tasks/activities. $teamColumn may be
     * null for records without teams (activities).
     */
    public function scopeQuery(
        Builder $query,
        OrganizationMembership $membership,
        string $ownerColumn = 'owner_membership_id',
        ?string $teamColumn = 'team_id',
        ?string $creatorColumn = null,
        string $table = ''
    ): Builder {
        $scope = $this->recordScopeFor($membership);
        $prefix = $table !== '' ? $table.'.' : '';
        $owner = $prefix.$ownerColumn;
        $team = $teamColumn !== null ? $prefix.$teamColumn : null;
        $creator = $creatorColumn !== null ? $prefix.$creatorColumn : null;
        $membershipId = (int) $membership->getKey();

        if ($scope === 'organization') {
            return $query;
        }

        if ($scope === 'own') {
            return $query->where(function (Builder $inner) use ($owner, $creator, $membershipId): void {
                $inner->where($owner, $membershipId);

                if ($creator !== null) {
                    $inner->orWhere($creator, $membershipId);
                }
            });
        }

        if ($scope === 'team') {
            $memberIds = $this->teamMemberIdsFor($membership);
            $teamIds = $this->teamIdsFor($membership);

            return $query->where(function (Builder $inner) use ($owner, $team, $creator, $memberIds, $teamIds, $membershipId): void {
                $inner->whereIn($owner, $memberIds);

                if ($teamIds !== [] && $team !== null) {
                    $inner->orWhereIn($team, $teamIds);
                }

                if ($creator !== null) {
                    $inner->orWhere($creator, $membershipId);
                }
            });
        }

        // No roles in a provisioned organization: see nothing.
        return $query->whereRaw('1 = 0');
    }

    /**
     * Assign roles to a membership (tenant-validated), replacing any
     * existing assignments when $sync is true. Clears memoized context.
     *
     * @param  iterable<Role|int>  $roles
     */
    public function assignRoles(OrganizationMembership $membership, iterable $roles, bool $sync = false): void
    {
        $roleIds = [];
        $pivot = [];

        foreach ($roles as $role) {
            $roleId = $role instanceof Role ? (int) $role->getKey() : (int) $role;
            $belongsToOrganization = Role::query()
                ->where('organization_id', $membership->organization_id)
                ->whereKey($roleId)
                ->exists();

            abort_unless($belongsToOrganization, 403, 'The selected role does not belong to the active organization.');

            $roleIds[] = $roleId;
            $pivot[$roleId] = ['organization_id' => $membership->organization_id];
        }

        DB::transaction(function () use ($membership, $pivot, $sync): void {
            if ($sync) {
                $membership->roles()->sync($pivot);
            } else {
                $membership->roles()->syncWithoutDetaching($pivot);
            }
        });

        $this->forget($membership);
    }

    /**
     * Whether any other active membership in the organization holds the
     * Organization Admin system role (used for last-admin protection).
     */
    public function organizationHasAnotherAdmin(int $organizationId, int $exceptMembershipId): bool
    {
        $adminRoleId = Role::query()
            ->where('organization_id', $organizationId)
            ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
            ->value('id');

        if ($adminRoleId === null) {
            return false;
        }

        return DB::table('membership_roles')
            ->where('membership_roles.organization_id', $organizationId)
            ->where('membership_roles.role_id', $adminRoleId)
            ->where('membership_roles.organization_membership_id', '!=', $exceptMembershipId)
            ->whereExists(function ($query) use ($organizationId, $exceptMembershipId): void {
                $query->selectRaw('1')
                    ->from('organization_memberships')
                    ->whereColumn('organization_memberships.id', 'membership_roles.organization_membership_id')
                    ->where('organization_memberships.organization_id', $organizationId)
                    ->where('organization_memberships.id', '!=', $exceptMembershipId)
                    ->where('organization_memberships.status', 'active');
            })
            ->exists();
    }

    public function isPlatformSuperAdmin(User $user): bool
    {
        return PlatformRole::query()
            ->where('slug', PlatformRole::SUPER_ADMIN_SLUG)
            ->whereHas('users', fn ($query) => $query->whereKey($user->getKey()))
            ->exists();
    }

    public function userCanPlatform(User $user, string $permission): bool
    {
        if (! PermissionRegistry::isPlatformCode($permission)) {
            return false;
        }

        return PlatformRole::query()
            ->whereHas('users', fn ($query) => $query->whereKey($user->getKey()))
            ->whereHas('permissions', fn ($query) => $query->where('code', $permission))
            ->exists();
    }

    /**
     * All platform permission rows (for the bootstrap command/seeder).
     *
     * @return list<string>
     */
    public function platformPermissionCodes(): array
    {
        return array_keys(PermissionRegistry::platformPermissions());
    }

    public function permissionIdByCode(string $code): ?int
    {
        $id = Permission::query()->where('code', $code)->value('id');

        return $id !== null ? (int) $id : null;
    }
}
