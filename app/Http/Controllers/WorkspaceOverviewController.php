<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class WorkspaceOverviewController extends Controller
{
    use AuthorizesTenantAccess;

    public function index(Request $request): InertiaResponse
    {
        $organization = $this->tenantOrganization($request);
        $membership = $this->tenantMembership($request);
        $authorizer = $this->authorizer();
        $organizationId = $organization->getKey();

        $canViewMembers = $authorizer->can($membership, 'members.view');

        $configuredTimezone = $organization->settings?->timezone;

        return Inertia::render('Workspace/Overview', [
            'organization' => [
                'id' => $organizationId,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'status' => $organization->status,
                'timezone' => is_string($configuredTimezone)
                    && in_array($configuredTimezone, \DateTimeZone::listIdentifiers(), true)
                    ? $configuredTimezone
                    : 'UTC',
                'defaultCurrency' => $organization->settings?->default_currency,
                'createdAt' => $organization->created_at?->toDateTimeString(),
            ],
            'isActiveWorkspace' => true,
            'membersTotal' => $canViewMembers
                ? OrganizationMembership::query()
                    ->where('organization_id', $organizationId)
                    ->count()
                : null,
            'pendingInvitations' => $canViewMembers
                ? OrganizationInvitation::query()
                    ->where('organization_id', $organizationId)
                    ->where('status', 'pending')
                    ->where('expires_at', '>', now())
                    ->count()
                : null,
            'canViewTeams' => $authorizer->can($membership, 'teams.view'),
            'canManageOrganizationSettings' => $authorizer->can($membership, 'organization.settings.manage'),
        ]);
    }
}
