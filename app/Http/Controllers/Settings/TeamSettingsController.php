<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Controllers\Controller;
use App\Models\OrganizationMembership;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamSettingsController extends Controller
{
    use AuthorizesTenantAccess;

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'teams.view');

        $organization = $this->tenantOrganization($request);
        $organizationId = $organization->getKey();

        $teams = Team::query()
            ->where('organization_id', $organizationId)
            ->with([
                'managerMembership.user:id,name',
                'memberships' => fn ($query) => $query
                    ->where('team_memberships.organization_id', $organizationId)
                    ->orderBy('organization_memberships.id'),
                'memberships.user',
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Team $team): array => [
                'id' => $team->getKey(),
                'name' => $team->name,
                'description' => $team->description,
                'status' => $team->status,
                'managerMembershipId' => $team->manager_membership_id,
                'managerName' => $team->managerMembership?->user?->name,
                'memberCount' => $team->memberships->count(),
                'members' => $team->memberships->map(fn (OrganizationMembership $membership): array => [
                    'id' => $membership->getKey(),
                    'name' => $membership->user?->name ?? 'Organization member',
                    'email' => $membership->user?->email ?? '',
                ])->values(),
            ])
            ->values();

        $availableMembers = OrganizationMembership::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get()
            ->map(fn (OrganizationMembership $membership): array => [
                'id' => $membership->getKey(),
                'name' => $membership->user?->name ?? 'Organization member',
                'email' => $membership->user?->email ?? '',
            ])
            ->values();

        return Inertia::render('Settings/Teams', [
            'teams' => $teams,
            'availableMembers' => $availableMembers,
            'canManage' => $this->authorizer()->can($this->tenantMembership($request), 'teams.manage'),
            'search' => (string) $request->query('search', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'teams.manage');

        $organization = $this->tenantOrganization($request);
        $membership = $this->tenantMembership($request);
        $validated = $this->validateTeam($request, $organization->getKey());

        Team::query()->create([
            'organization_id' => $organization->getKey(),
            'name' => $validated['name'],
            'slug' => $this->uniqueSlug((int) $organization->getKey(), $validated['name']),
            'description' => $validated['description'] ?? null,
            'status' => 'active',
            'manager_membership_id' => $validated['manager_membership_id'] ?? null,
            'created_by_membership_id' => $membership->getKey(),
        ]);

        return redirect()->route('settings.teams')
            ->with('success', 'Team created.');
    }

    public function update(Request $request, int $teamId): RedirectResponse
    {
        $this->authorizePermission($request, 'teams.manage');

        $team = $this->teamForOrganization($request, $teamId);
        $validated = $this->validateTeam($request, (int) $team->organization_id);

        $team->forceFill([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'manager_membership_id' => $validated['manager_membership_id'] ?? null,
        ])->save();

        return redirect()->route('settings.teams')
            ->with('success', 'Team updated.');
    }

    public function destroy(Request $request, int $teamId): RedirectResponse
    {
        $this->authorizePermission($request, 'teams.manage');
        $team = $this->teamForOrganization($request, $teamId);
        $team->delete();

        return redirect()->route('settings.teams')
            ->with('success', "Team '{$team->name}' deleted.");
    }

    public function addMember(Request $request, int $teamId): RedirectResponse
    {
        $this->authorizePermission($request, 'teams.manage');
        $team = $this->teamForOrganization($request, $teamId);

        $validated = $request->validate([
            'membership_id' => [
                'required',
                'integer',
                Rule::exists('organization_memberships', 'id')
                    ->where('organization_id', $team->organization_id)
                    ->where('status', 'active'),
            ],
        ]);

        $membershipId = (int) $validated['membership_id'];
        $alreadyMember = DB::table('team_memberships')
            ->where('organization_id', $team->organization_id)
            ->where('team_id', $team->getKey())
            ->where('organization_membership_id', $membershipId)
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'membership_id' => 'This member already belongs to the team.',
            ]);
        }

        DB::table('team_memberships')->insert([
            'organization_id' => $team->organization_id,
            'team_id' => $team->getKey(),
            'organization_membership_id' => $membershipId,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('settings.teams')
            ->with('success', 'Member added to the team.');
    }

    public function removeMember(Request $request, int $teamId, int $membershipId): RedirectResponse
    {
        $this->authorizePermission($request, 'teams.manage');
        $team = $this->teamForOrganization($request, $teamId);

        $deleted = DB::table('team_memberships')
            ->where('organization_id', $team->organization_id)
            ->where('team_id', $team->getKey())
            ->where('organization_membership_id', $membershipId)
            ->delete();

        if ($deleted === 0) {
            abort(404);
        }

        if ((int) $team->manager_membership_id === $membershipId) {
            $team->forceFill(['manager_membership_id' => null])->save();
        }

        $this->authorizer()->forgetOrganization((int) $team->organization_id);

        return redirect()->route('settings.teams')
            ->with('success', 'Member removed from the team.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTeam(Request $request, int $organizationId): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'manager_membership_id' => [
                'nullable',
                'integer',
                Rule::exists('organization_memberships', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
        ]);
    }

    private function teamForOrganization(Request $request, int $teamId): Team
    {
        return Team::query()
            ->where('organization_id', $this->tenantOrganization($request)->getKey())
            ->findOrFail($teamId);
    }

    private function uniqueSlug(int $organizationId, string $name): string
    {
        $base = Str::slug($name) ?: 'team';
        $slug = $base;
        $suffix = 2;

        while (Team::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
