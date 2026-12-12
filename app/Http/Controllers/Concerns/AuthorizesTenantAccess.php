<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\AuthorizationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Shared permission and record-scope enforcement for tenant CRM
 * controllers. Every check is performed server-side against the
 * active membership resolved by ResolveActiveOrganization.
 */
trait AuthorizesTenantAccess
{
    protected function tenantOrganization(Request $request): Organization
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );

        abort_unless($organization instanceof Organization, 403);

        return $organization;
    }

    protected function tenantMembership(Request $request): OrganizationMembership
    {
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        abort_unless($membership instanceof OrganizationMembership, 403);

        return $membership;
    }

    protected function authorizer(): AuthorizationService
    {
        return app(AuthorizationService::class);
    }

    protected function authorizePermission(Request $request, string $permission): void
    {
        abort_unless(
            $this->authorizer()->can($this->tenantMembership($request), $permission),
            403,
            'You do not have permission to perform this action.'
        );
    }

    /**
     * Assigning a record to someone else additionally requires the
     * module's `assign` permission; assigning to yourself does not.
     */
    protected function authorizeAssignment(Request $request, string $module, ?int $targetMembershipId): void
    {
        if ($targetMembershipId === null) {
            return;
        }

        $membership = $this->tenantMembership($request);

        if ((int) $targetMembershipId !== (int) $membership->getKey()) {
            $this->authorizePermission($request, "{$module}.assign");
        }
    }

    /**
     * Abort with a safe 404 when the record is outside the caller's
     * record scope (mirrors cross-tenant behaviour, prevents IDOR
     * probing).
     */
    protected function ensureRecordAccessible(
        Request $request,
        Model $record,
        string $ownerAttribute = 'owner_membership_id',
        ?string $teamAttribute = 'team_id',
        ?string $creatorAttribute = 'created_by_membership_id'
    ): void {
        $ownerId = $record->getAttribute($ownerAttribute);
        $teamId = $teamAttribute !== null ? $record->getAttribute($teamAttribute) : null;
        $creatorId = $creatorAttribute !== null ? $record->getAttribute($creatorAttribute) : null;

        abort_unless(
            $this->authorizer()->canAccessRecord(
                $this->tenantMembership($request),
                $ownerId !== null ? (int) $ownerId : null,
                $teamId !== null ? (int) $teamId : null,
                $creatorId !== null ? (int) $creatorId : null
            ),
            404
        );
    }

    protected function scopeTenantQuery(
        Builder $query,
        Request $request,
        string $ownerColumn = 'owner_membership_id',
        ?string $teamColumn = 'team_id',
        ?string $creatorColumn = 'created_by_membership_id'
    ): Builder {
        return $this->authorizer()->scopeQuery(
            $query,
            $this->tenantMembership($request),
            $ownerColumn,
            $teamColumn,
            $creatorColumn
        );
    }
}
