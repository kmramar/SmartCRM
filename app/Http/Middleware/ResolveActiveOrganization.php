<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveActiveOrganization
{
    public const ORGANIZATION_ATTRIBUTE = 'activeOrganization';

    public const MEMBERSHIP_ATTRIBUTE = 'activeMembership';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            $request->session()->forget('active_organization_id');

            return redirect('/login');
        }

        $organizationId = filter_var(
            $request->session()->get('active_organization_id'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($organizationId !== false) {
            $organization = Organization::query()
                ->whereKey($organizationId)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->first();

            if ($organization) {
                $membership = $user->memberships()
                    ->where('organization_id', $organization->id)
                    ->where('status', 'active')
                    ->first();

                if ($membership instanceof OrganizationMembership) {
                    $request->attributes->set(self::ORGANIZATION_ATTRIBUTE, $organization);
                    $request->attributes->set(self::MEMBERSHIP_ATTRIBUTE, $membership);

                    return $next($request);
                }
            }
        }

        $request->session()->forget('active_organization_id');

        if (! $user->memberships()->exists()) {
            return redirect()->route('organizations.create');
        }

        return redirect()->route('organizations.select');
    }
}
