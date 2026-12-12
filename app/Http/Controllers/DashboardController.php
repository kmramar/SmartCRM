<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\DashboardData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    use AuthorizesTenantAccess;

    public function __construct(private readonly DashboardData $dashboard) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizePermission($request, 'dashboard.view');
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        abort_unless(
            $organization instanceof Organization && $membership instanceof OrganizationMembership,
            403
        );

        return Inertia::render('Dashboard', $this->dashboard->forRequest($request, $organization, $membership));
    }
}
