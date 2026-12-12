<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\DefaultPipelineProvisioner;
use App\Services\OrganizationProvisioner;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Organizations/Create');
    }

    public function select(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->memberships()->exists()) {
            return redirect()->route('organizations.create');
        }

        $organizations = $user->memberships()
            ->where('status', 'active')
            ->whereHas('organization', fn ($query) => $query->where('status', 'active'))
            ->with('organization:id,name,slug')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->organization->id,
                'name' => $membership->organization->name,
                'slug' => $membership->organization->slug,
            ])
            ->values()
            ->all();

        return Inertia::render('Organizations/Select', [
            'organizations' => $organizations,
        ]);
    }

    public function store(
        Request $request,
        OrganizationProvisioner $provisioner,
        DefaultPipelineProvisioner $pipelineProvisioner
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $slug = $this->organizationSlug($validated['name'], (string) $user->getAuthIdentifier());

        $alreadyBelongsToOrganization = Organization::query()
            ->where('slug', $slug)
            ->whereHas('memberships', fn ($query) => $query->where(
                'user_id',
                $user->getAuthIdentifier()
            ))
            ->exists();

        if ($alreadyBelongsToOrganization) {
            throw ValidationException::withMessages([
                'name' => 'You have already created an organization with this name.',
            ]);
        }

        try {
            $organization = $provisioner->provision(
                $validated['name'],
                $slug,
                $user,
                $pipelineProvisioner
            );
        } catch (QueryException $exception) {
            if (! $this->isOrganizationSlugConflict($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => 'An organization with this name already exists for your account.',
            ]);
        }

        $request->session()->put('active_organization_id', $organization->id);

        return redirect('/')
            ->with('success', 'Your organization has been created successfully.');
    }

    public function switchOrganization(Request $request): RedirectResponse
    {
        $unexpectedFields = array_diff(
            array_keys($request->except('_token')),
            ['organization_id']
        );

        if ($unexpectedFields !== []) {
            throw ValidationException::withMessages([
                'organization_id' => 'Only an organization identifier may be submitted.',
            ]);
        }

        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'min:1'],
        ]);

        $user = $request->user();
        $organization = Organization::query()
            ->whereKey($validated['organization_id'])
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first();

        if (! $organization || ! $user) {
            abort(403, 'You are not authorized to select this organization.');
        }

        $hasActiveMembership = $user->memberships()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->exists();

        if (! $hasActiveMembership) {
            abort(403, 'You are not authorized to select this organization.');
        }

        $request->session()->put('active_organization_id', $organization->id);

        return back()->with('success', 'Active organization changed successfully.');
    }

    private function organizationSlug(string $name, string $userId): string
    {
        $base = Str::slug($name) ?: 'organization';
        $ownerSuffix = substr(hash('sha256', $userId), 0, 12);

        return Str::substr($base, 0, 230).'-'.$ownerSuffix;
    }

    private function isOrganizationSlugConflict(QueryException $exception): bool
    {
        return ($exception->errorInfo[1] ?? null) === 1062
            && str_contains($exception->getMessage(), 'organizations_slug_unique');
    }
}
