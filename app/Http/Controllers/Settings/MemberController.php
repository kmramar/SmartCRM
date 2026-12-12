<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InviteRequest;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Services\DefaultRoleProvisioner;
use App\Services\WorkspaceNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    use AuthorizesTenantAccess;

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'members.view');

        $organization = $this->tenantOrganization($request);
        $organizationId = $organization->getKey();
        $actor = $this->tenantMembership($request);
        $authorizer = $this->authorizer();

        $members = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->with([
                'user:id,name,email',
                'roles' => fn ($query) => $query->orderBy('name'),
                'teamMemberships.team:id,name',
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (OrganizationMembership $membership): array => [
                'id' => $membership->getKey(),
                'name' => $membership->user?->name ?? 'Unknown member',
                'email' => $membership->user?->email ?? '',
                'status' => $membership->status,
                'joinedAt' => $membership->joined_at?->toDateString(),
                'isCurrentUser' => (int) $membership->getKey() === (int) $actor->getKey(),
                'roles' => $membership->roles->map(fn (Role $role): array => [
                    'id' => $role->getKey(),
                    'name' => $role->name,
                    'slug' => $role->slug,
                ])->values(),
                'teams' => $membership->teamMemberships
                    ->map(fn ($teamMembership): ?string => $teamMembership->team?->name)
                    ->filter()
                    ->values(),
            ])
            ->values();

        $invitations = OrganizationInvitation::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->with('inviter.user:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (OrganizationInvitation $invitation): array => [
                'id' => $invitation->getKey(),
                'email' => $invitation->email,
                'status' => $invitation->expires_at !== null && $invitation->expires_at->isPast() ? 'expired' : 'pending',
                'expiresAt' => $invitation->expires_at?->toDateTimeString(),
                'invitedBy' => $invitation->inviter?->user?->name ?? 'Organization member',
                'createdAt' => $invitation->created_at?->toDateTimeString(),
            ])
            ->values();

        $roles = Role::query()
            ->where('organization_id', $organizationId)
            ->with('permissions:id,code,scope')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->filter(fn (Role $role): bool => $authorizer->canAssignRole($actor, $role))
            ->map(fn (Role $role): array => [
                'id' => $role->getKey(),
                'name' => $role->name,
                'slug' => $role->slug,
                'isSystem' => (bool) $role->is_system,
                'recordScope' => $role->record_scope,
            ])
            ->values();

        return Inertia::render('Settings/Members', [
            'members' => $members,
            'invitations' => $invitations,
            'roles' => $roles,
            'currentMembershipId' => $actor->getKey(),
            'canManage' => $authorizer->can($actor, 'members.manage'),
            'search' => (string) $request->query('search', ''),
        ]);
    }

    public function invite(InviteRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'members.manage');

        $organization = $this->tenantOrganization($request);
        $membership = $this->tenantMembership($request);
        $email = Str::lower(trim((string) $request->validated('email')));

        $alreadyMember = OrganizationMembership::query()
            ->where('organization_id', $organization->getKey())
            ->whereHas('user', fn ($query) => $query->whereRaw('LOWER(email) = ?', [$email]))
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'email' => 'This user is already a member of the organization.',
            ]);
        }

        $pendingExists = OrganizationInvitation::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'pending')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->exists();

        if ($pendingExists) {
            throw ValidationException::withMessages([
                'email' => 'A pending invitation already exists for this email. Resend it instead.',
            ]);
        }

        $token = Str::random(64);

        OrganizationInvitation::query()->create([
            'organization_id' => $organization->getKey(),
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'invited_by_membership_id' => $membership->getKey(),
            'status' => 'pending',
            'expires_at' => now()->addDays(7),
        ]);

        // Notify the invited account when it already exists; the
        // plaintext token itself is never exposed (see below).
        app(WorkspaceNotifier::class)->notifyInvitation($organization, $membership, $email);

        // The plaintext token is intentionally never exposed in props
        // or flash data. Delivery happens through the invitation
        // channel configured for the deployment; in local setups the
        // accepting user opens /invitations/accept with their token.
        return redirect()->route('settings.members')
            ->with('success', "Invitation created for {$email}. It expires in 7 days.");
    }

    public function resend(Request $request, int $invitationId): RedirectResponse
    {
        $this->authorizePermission($request, 'members.manage');
        $invitation = $this->invitationForOrganization($request, $invitationId);

        if ($invitation->status !== 'pending') {
            throw ValidationException::withMessages([
                'invitation' => 'Only pending invitations can be resent.',
            ]);
        }

        $invitation->forceFill([
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(7),
        ])->save();

        return redirect()->route('settings.members')
            ->with('success', "Invitation for {$invitation->email} resent.");
    }

    public function revoke(Request $request, int $invitationId): RedirectResponse
    {
        $this->authorizePermission($request, 'members.manage');
        $invitation = $this->invitationForOrganization($request, $invitationId);

        if ($invitation->status !== 'pending') {
            throw ValidationException::withMessages([
                'invitation' => 'Only pending invitations can be revoked.',
            ]);
        }

        $invitation->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
        ])->save();

        return redirect()->route('settings.members')
            ->with('success', "Invitation for {$invitation->email} revoked.");
    }

    public function updateRoles(Request $request, int $membershipId): RedirectResponse
    {
        $this->authorizePermission($request, 'members.manage');

        $organization = $this->tenantOrganization($request);
        $actor = $this->tenantMembership($request);
        $target = $this->membershipForOrganization($request, $membershipId);

        $validated = $request->validate([
            'role_ids' => ['present', 'array'],
            'role_ids.*' => [
                'integer',
                Rule::exists('roles', 'id')->where('organization_id', $organization->getKey()),
            ],
        ]);

        $roleIds = array_values(array_unique(array_map('intval', $validated['role_ids'])));
        $roles = Role::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $roleIds)
            ->with('permissions:id,code,scope')
            ->get();

        foreach ($roles as $role) {
            if (! $this->authorizer()->canAssignRole($actor, $role)) {
                abort(403, 'You cannot assign a role with permissions beyond your own.');
            }
        }

        $this->assertNotLastAdminRemoval($target, $roleIds);

        $this->authorizer()->assignRoles($target, $roles->all(), sync: true);

        return redirect()->route('settings.members')
            ->with('success', 'Member roles updated.');
    }

    public function updateStatus(Request $request, int $membershipId): RedirectResponse
    {
        $this->authorizePermission($request, 'members.manage');

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'suspended'])],
        ]);

        $target = $this->membershipForOrganization($request, $membershipId);

        if ($validated['status'] === 'suspended') {
            $this->assertNotLastAdminRemoval($target, []);
        }

        $target->forceFill(['status' => $validated['status']])->save();
        $this->authorizer()->forget($target);

        return redirect()->route('settings.members')
            ->with('success', $validated['status'] === 'active'
                ? 'Member reactivated.'
                : 'Member deactivated. Their access is suspended immediately.');
    }

    /**
     * Removal revokes access (suspends the membership, removes team
     * assignments and roles) while preserving every historical CRM
     * record that references this membership.
     */
    public function destroy(Request $request, int $membershipId): RedirectResponse
    {
        $this->authorizePermission($request, 'members.manage');
        $target = $this->membershipForOrganization($request, $membershipId);
        $this->assertNotLastAdminRemoval($target, []);

        DB::transaction(function () use ($target): void {
            DB::table('team_memberships')
                ->where('organization_id', $target->organization_id)
                ->where('organization_membership_id', $target->getKey())
                ->delete();

            DB::table('membership_roles')
                ->where('organization_id', $target->organization_id)
                ->where('organization_membership_id', $target->getKey())
                ->delete();

            $target->forceFill(['status' => 'suspended'])->save();
        });

        $this->authorizer()->forget($target);

        return redirect()->route('settings.members')
            ->with('success', 'Member removed. Access revoked; historical records are preserved.');
    }

    private function membershipForOrganization(Request $request, int $membershipId): OrganizationMembership
    {
        return OrganizationMembership::query()
            ->where('organization_id', $this->tenantOrganization($request)->getKey())
            ->findOrFail($membershipId);
    }

    private function invitationForOrganization(Request $request, int $invitationId): OrganizationInvitation
    {
        return OrganizationInvitation::query()
            ->where('organization_id', $this->tenantOrganization($request)->getKey())
            ->findOrFail($invitationId);
    }

    /**
     * Block demotion/suspension/removal that would leave the
     * organization without any Organization Admin. No-op for legacy
     * organizations that have no admin role provisioned yet.
     *
     * @param  list<int>  $newRoleIds  Roles the member would keep (empty = none).
     */
    private function assertNotLastAdminRemoval(OrganizationMembership $target, array $newRoleIds): void
    {
        $organizationId = (int) $target->organization_id;
        $adminRoleId = Role::query()
            ->where('organization_id', $organizationId)
            ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
            ->value('id');

        if ($adminRoleId === null) {
            return;
        }

        $isAdmin = DB::table('membership_roles')
            ->where('organization_id', $organizationId)
            ->where('organization_membership_id', $target->getKey())
            ->where('role_id', $adminRoleId)
            ->exists();

        if (! $isAdmin || in_array((int) $adminRoleId, array_map('intval', $newRoleIds), true)) {
            return;
        }

        if (! $this->authorizer()->organizationHasAnotherAdmin($organizationId, (int) $target->getKey())) {
            throw ValidationException::withMessages([
                'membership' => 'This member is the last Organization Admin and cannot be demoted, suspended or removed.',
            ]);
        }
    }
}
