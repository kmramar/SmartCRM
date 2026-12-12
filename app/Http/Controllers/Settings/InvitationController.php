<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Services\DefaultRoleProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Invitations/Accept', [
            'token' => (string) $request->query('token', ''),
            'email' => $request->user()?->email,
        ]);
    }

    public function accept(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $user = $request->user();
        $invitation = OrganizationInvitation::query()
            ->where('token_hash', hash('sha256', $validated['token']))
            ->first();

        if (! $invitation instanceof OrganizationInvitation || $invitation->status !== 'pending') {
            throw ValidationException::withMessages([
                'token' => 'This invitation link is invalid.',
            ]);
        }

        if ($invitation->expires_at !== null && $invitation->expires_at->isPast()) {
            $invitation->forceFill(['status' => 'expired'])->save();

            throw ValidationException::withMessages([
                'token' => 'This invitation has expired. Ask an organization admin to resend it.',
            ]);
        }

        if (strtolower((string) $user->email) !== strtolower((string) $invitation->email)) {
            throw ValidationException::withMessages([
                'token' => 'This invitation was issued to a different email address than your account.',
            ]);
        }

        $alreadyMember = OrganizationMembership::query()
            ->where('organization_id', $invitation->organization_id)
            ->where('user_id', $user->getKey())
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'token' => 'You are already a member of this organization.',
            ]);
        }

        $membership = DB::transaction(function () use ($invitation, $user): OrganizationMembership {
            $membership = OrganizationMembership::query()->create([
                'organization_id' => $invitation->organization_id,
                'user_id' => $user->getKey(),
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $invitation->forceFill([
                'status' => 'accepted',
                'accepted_by_membership_id' => $membership->getKey(),
                'accepted_at' => now(),
            ])->save();

            return $membership;
        });

        $organization = $membership->organization()->firstOrFail();
        $provisioner = app(DefaultRoleProvisioner::class);
        $provisioner->provision($organization);
        $teamMemberRole = DefaultRoleProvisioner::teamMemberRole($organization);

        if ($teamMemberRole !== null) {
            DB::table('membership_roles')->insertOrIgnore([
                'organization_id' => $organization->getKey(),
                'organization_membership_id' => $membership->getKey(),
                'role_id' => $teamMemberRole->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $request->session()->put('active_organization_id', $organization->getKey());

        return redirect('/')->with('success', 'Welcome! You have joined '.($organization->name ?? 'the organization').'.');
    }
}
