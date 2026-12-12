<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\AuthorizesTenantAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\RoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    use AuthorizesTenantAccess;

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'roles.view');

        $organization = $this->tenantOrganization($request);
        $membership = $this->tenantMembership($request);
        $authorizer = $this->authorizer();

        $roles = Role::query()
            ->where('organization_id', $organization->getKey())
            ->with('permissions:id,code,scope')
            ->withCount(['memberships' => fn ($query) => $query
                ->where('membership_roles.organization_id', $organization->getKey())])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => [
                'id' => $role->getKey(),
                'name' => $role->name,
                'slug' => $role->slug,
                'description' => $role->description,
                'isSystem' => (bool) $role->is_system,
                'recordScope' => $role->record_scope,
                'memberCount' => (int) $role->memberships_count,
                'permissions' => $role->permissionCodes(),
                'assignable' => $authorizer->canAssignRole($membership, $role),
            ])
            ->values();

        return Inertia::render('Settings/Roles', [
            'roles' => $roles,
            'permissionModules' => PermissionRegistry::organizationModules(),
            'recordScopes' => PermissionRegistry::recordScopes(),
            'actorPermissions' => $authorizer->permissionsFor($membership),
            'canManage' => $authorizer->can($membership, 'roles.manage'),
        ]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $this->authorizePermission($request, 'roles.manage');
        $organization = $this->tenantOrganization($request);
        $validated = $request->validated();
        $this->assertGrantable($request, $validated['permissions'] ?? []);

        $role = DB::transaction(function () use ($organization, $validated): Role {
            $role = Role::query()->create([
                'organization_id' => $organization->getKey(),
                'name' => $validated['name'],
                'slug' => $this->uniqueSlug($organization->getKey(), $validated['name']),
                'description' => $validated['description'] ?? null,
                'is_system' => false,
                'record_scope' => $validated['record_scope'],
            ]);

            $this->syncPermissions($role, $validated['permissions'] ?? []);

            return $role;
        });

        $this->authorizer()->forgetOrganization((int) $organization->getKey());

        return redirect()->route('settings.roles')
            ->with('success', "Role '{$role->name}' created.");
    }

    public function update(RoleRequest $request, int $roleId): RedirectResponse
    {
        $this->authorizePermission($request, 'roles.manage');
        $membership = $this->tenantMembership($request);

        if (! $this->authorizer()->can($membership, 'roles.manage')) {
            abort(403);
        }

        $validated = $request->validated();
        $role = $this->roleForOrganization($request, $roleId);
        $this->assertNotSystem($role);
        $this->assertGrantable($request, $validated['permissions'] ?? []);

        DB::transaction(function () use ($role, $validated): void {
            $role->forceFill([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'record_scope' => $validated['record_scope'],
            ])->save();

            $this->syncPermissions($role, $validated['permissions'] ?? []);
        });

        $this->authorizer()->forgetOrganization((int) $role->organization_id);

        return redirect()->route('settings.roles')
            ->with('success', "Role '{$role->name}' updated.");
    }

    public function destroy(Request $request, int $roleId): RedirectResponse
    {
        $this->authorizePermission($request, 'roles.manage');
        $role = $this->roleForOrganization($request, $roleId);
        $this->assertNotSystem($role);

        $assigned = DB::table('membership_roles')
            ->where('organization_id', $role->organization_id)
            ->where('role_id', $role->getKey())
            ->exists();

        if ($assigned) {
            throw ValidationException::withMessages([
                'role' => 'This role is still assigned to members and cannot be deleted. Reassign those members first.',
            ]);
        }

        $name = $role->name;

        DB::transaction(function () use ($role): void {
            DB::table('role_permissions')
                ->where('organization_id', $role->organization_id)
                ->where('role_id', $role->getKey())
                ->delete();
            $role->delete();
        });

        $this->authorizer()->forgetOrganization((int) $role->organization_id);

        return redirect()->route('settings.roles')
            ->with('success', "Role '{$name}' deleted.");
    }

    public function duplicate(Request $request, int $roleId): RedirectResponse
    {
        $this->authorizePermission($request, 'roles.manage');
        $source = $this->roleForOrganization($request, $roleId);
        $codes = $source->permissionCodes();
        $this->assertGrantable($request, $codes);

        $copy = DB::transaction(function () use ($source, $codes): Role {
            $name = Str::limit($source->name.' (Copy)', 100, '');

            $role = Role::query()->create([
                'organization_id' => $source->organization_id,
                'name' => $name,
                'slug' => $this->uniqueSlug((int) $source->organization_id, $name),
                'description' => $source->description,
                'is_system' => false,
                'record_scope' => $source->record_scope,
            ]);

            $this->syncPermissions($role, $codes);

            return $role;
        });

        return redirect()->route('settings.roles')
            ->with('success', "Role '{$source->name}' duplicated as '{$copy->name}'.");
    }

    private function roleForOrganization(Request $request, int $roleId): Role
    {
        return Role::query()
            ->where('organization_id', $this->tenantOrganization($request)->getKey())
            ->findOrFail($roleId);
    }

    private function assertNotSystem(Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'System roles cannot be modified or deleted.',
            ]);
        }
    }

    /**
     * @param  list<string>  $codes
     */
    private function assertGrantable(Request $request, array $codes): void
    {
        $codes = array_values(array_unique($codes));

        if (! $this->authorizer()->canGrant($this->tenantMembership($request), $codes)) {
            throw ValidationException::withMessages([
                'permissions' => 'You cannot grant permissions you do not hold yourself.',
            ]);
        }
    }

    /**
     * @param  list<string>  $codes
     */
    private function syncPermissions(Role $role, array $codes): void
    {
        $codes = array_values(array_unique($codes));

        $permissionIds = Permission::query()
            ->where('scope', PermissionRegistry::SCOPE_ORGANIZATION)
            ->whereIn('code', $codes)
            ->pluck('id')
            ->values();

        $sync = [];
        foreach ($permissionIds as $permissionId) {
            $sync[(int) $permissionId] = [
                'organization_id' => $role->organization_id,
                'permission_scope' => PermissionRegistry::SCOPE_ORGANIZATION,
            ];
        }

        $role->permissions()->sync($sync);
    }

    private function uniqueSlug(int $organizationId, string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $suffix = 2;

        while (Role::query()
            ->where('organization_id', $organizationId)
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
