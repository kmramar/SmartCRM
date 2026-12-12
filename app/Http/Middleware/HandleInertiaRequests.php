<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\AuthorizationService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'success' => fn () => $request->session()->get('success'),
            ],
            'authUser' => fn () => $request->user() ? [
                'name' => $request->user()->name,
            ] : null,
            'tenantContext' => fn () => $this->tenantContext($request),
            'authorization' => fn () => $this->authorizationContext($request),
            'notificationCenter' => fn () => $this->notificationCenter($request),
        ]);
    }

    /**
     * Minimal, safe RBAC context for navigation/UI hints only.
     * Server-side checks remain authoritative; resolves fresh for the
     * active membership on every request, so a workspace switch can
     * never leak the previous workspace's permissions.
     */
    private function authorizationContext(Request $request): ?array
    {
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        if (! $membership instanceof OrganizationMembership) {
            return null;
        }

        $authorizer = app(AuthorizationService::class);
        $context = $authorizer->contextFor($membership);
        $user = $request->user();

        return [
            'roles' => $context['roles'],
            'permissions' => $context['permissions'],
            'recordScope' => $context['recordScope'],
            'isPlatformSuperAdmin' => $user ? $authorizer->isPlatformSuperAdmin($user) : false,
        ];
    }

    private function tenantContext(Request $request): ?array
    {
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );
        $membership = $request->attributes->get(
            ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE
        );

        if (! $organization instanceof Organization
            || ! $membership instanceof OrganizationMembership) {
            return null;
        }

        $configuredTimezone = $organization->settings?->timezone;

        return [
            'organization' => [
                'id' => $organization->getKey(),
                'name' => $organization->name,
                'slug' => $organization->slug,
                'timezone' => is_string($configuredTimezone)
                    && in_array($configuredTimezone, \DateTimeZone::listIdentifiers(), true)
                    ? $configuredTimezone
                    : 'UTC',
            ],
            'membership' => [
                'id' => $membership->getKey(),
                'status' => $membership->status,
            ],
            'organizations' => $request->user()
                ->memberships()
                ->where('status', 'active')
                ->whereHas('organization', fn ($query) => $query->where('status', 'active'))
                ->with('organization:id,name,slug')
                ->get()
                ->map(fn (OrganizationMembership $activeMembership) => [
                    'id' => $activeMembership->organization->getKey(),
                    'name' => $activeMembership->organization->name,
                    'slug' => $activeMembership->organization->slug,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The authenticated user's notifications for the active
     * organization only, newest first. Organization scoping is
     * applied server-side against the payload recorded when the
     * notification was created, never from client input.
     */
    private function notificationCenter(Request $request): array
    {
        $user = $request->user();
        $organization = $request->attributes->get(
            ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE
        );

        if (! $user || ! $organization instanceof Organization) {
            return [
                'unreadCount' => 0,
                'items' => [],
            ];
        }

        $baseQuery = $user->notifications()
            ->where('data->organization_id', (int) $organization->getKey());

        $unreadCount = (clone $baseQuery)
            ->whereNull('read_at')
            ->count();

        $items = (clone $baseQuery)
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn ($notification): array => [
                'id' => (string) $notification->getKey(),
                'type' => $notification->data['type'] ?? null,
                'title' => $notification->data['title'] ?? 'Notification',
                'message' => $notification->data['message'] ?? '',
                'url' => $notification->data['url'] ?? null,
                'read' => $notification->read_at !== null,
                'createdAt' => $notification->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'unreadCount' => $unreadCount,
            'items' => $items,
        ];
    }
}
