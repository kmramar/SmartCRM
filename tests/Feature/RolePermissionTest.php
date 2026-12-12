<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\DefaultRoleProvisioner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_guest_cannot_access_settings_pages(): void
    {
        $this->get('/settings/roles')->assertRedirect('/login');
        $this->get('/settings/profile')->assertRedirect('/login');
        $this->get('/settings/teams')->assertRedirect('/login');
    }

    public function test_organization_admin_can_create_edit_duplicate_and_delete_custom_roles(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $this->get('/settings/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Roles')
                ->has('roles', 3)
                ->has('permissionModules.leads.actions.view'));

        $this->post('/settings/roles', [
            'name' => 'Sales Rep',
            'description' => 'Front-line sellers',
            'record_scope' => 'own',
            'permissions' => ['dashboard.view', 'leads.view', 'leads.create', 'leads.edit'],
        ])->assertRedirect(route('settings.roles'));

        $role = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', 'sales-rep')
            ->firstOrFail();
        $this->assertFalse((bool) $role->is_system);
        $this->assertEqualsCanonicalizing(
            ['dashboard.view', 'leads.create', 'leads.edit', 'leads.view'],
            $role->fresh()->permissionCodes(),
        );

        $this->put("/settings/roles/{$role->id}", [
            'name' => 'Senior Sales Rep',
            'description' => 'Updated',
            'record_scope' => 'team',
            'permissions' => ['dashboard.view', 'leads.view', 'deals.view'],
        ])->assertRedirect(route('settings.roles'));

        $role->refresh();
        $this->assertSame('Senior Sales Rep', $role->name);
        $this->assertSame('team', $role->record_scope);
        $this->assertEqualsCanonicalizing(['dashboard.view', 'deals.view', 'leads.view'], $role->permissionCodes());

        $this->post("/settings/roles/{$role->id}/duplicate")
            ->assertRedirect(route('settings.roles'));

        $duplicate = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', 'senior-sales-rep-copy')
            ->firstOrFail();
        $this->assertFalse((bool) $duplicate->is_system);
        $this->assertSame($role->permissionCodes(), $duplicate->permissionCodes());

        $this->delete("/settings/roles/{$duplicate->id}")
            ->assertRedirect(route('settings.roles'));

        $this->assertFalse(Role::query()->whereKey($duplicate->id)->exists());
    }

    public function test_system_roles_cannot_be_modified_or_deleted(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $manager = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::MANAGER_SLUG)
            ->firstOrFail();

        $this->put("/settings/roles/{$manager->id}", [
            'name' => 'Hacked Manager',
            'record_scope' => 'organization',
            'permissions' => ['leads.delete'],
        ])->assertSessionHasErrors('role');

        $this->delete("/settings/roles/{$manager->id}")
            ->assertSessionHasErrors('role');

        $manager->refresh();
        $this->assertSame('Manager', $manager->name);
        $this->assertNotContains('leads.delete', $manager->permissionCodes());
    }

    public function test_role_with_members_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipOf($user, $organization);

        $this->post('/settings/roles', [
            'name' => 'Assigned Role',
            'record_scope' => 'own',
            'permissions' => ['dashboard.view'],
        ])->assertRedirect(route('settings.roles'));

        $role = Role::query()->where('organization_id', $organization->id)->where('slug', 'assigned-role')->firstOrFail();
        app(AuthorizationService::class)->assignRoles($membership, [$role]);

        $this->delete("/settings/roles/{$role->id}")
            ->assertSessionHasErrors('role');

        $this->assertTrue(Role::query()->whereKey($role->id)->exists());
    }

    public function test_manager_cannot_view_or_manage_roles_but_admin_can(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $managerUser = User::factory()->create();
        $managerMembership = $this->createMembership($organization, $managerUser, DefaultRoleProvisioner::MANAGER_SLUG);

        $this->actingAs($managerUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/settings/roles')->assertForbidden();
        $this->post('/settings/roles', [
            'name' => 'Nope',
            'record_scope' => 'own',
            'permissions' => ['dashboard.view'],
        ])->assertForbidden();

        $this->assertFalse(Role::query()
            ->where('organization_id', $organization->id)
            ->where('name', 'Nope')
            ->exists());
        $this->assertNotNull($managerMembership);
    }

    public function test_permission_escalation_is_rejected_when_granting_unheld_permissions(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        // Custom role: may manage roles, but only holds leads.view.
        $this->post('/settings/roles', [
            'name' => 'Role Manager',
            'record_scope' => 'own',
            'permissions' => ['dashboard.view', 'roles.view', 'roles.manage', 'leads.view'],
        ])->assertRedirect(route('settings.roles'));

        $role = Role::query()->where('organization_id', $organization->id)->where('slug', 'role-manager')->firstOrFail();
        $limitedUser = User::factory()->create();
        $limitedMembership = $this->createMembership($organization, $limitedUser);
        app(AuthorizationService::class)->assignRoles($limitedMembership, [$role]);

        $this->actingAs($limitedUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->post('/settings/roles', [
            'name' => 'Escalated',
            'record_scope' => 'organization',
            'permissions' => ['dashboard.view', 'leads.delete'],
        ])->assertSessionHasErrors('permissions');

        $this->assertFalse(Role::query()
            ->where('organization_id', $organization->id)
            ->where('name', 'Escalated')
            ->exists());
    }

    public function test_unassigned_membership_in_provisioned_organization_has_no_access(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $noRoleUser = User::factory()->create();
        OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $noRoleUser->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($noRoleUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/leads')->assertForbidden();
        $this->get('/settings/profile')->assertOk();
    }

    public function test_legacy_membership_without_any_roles_structure_keeps_access(): void
    {
        // Pre-RBAC organization: no roles exist at all for it.
        $user = User::factory()->create();
        $organization = Organization::query()->create([
            'name' => 'Legacy Workspace',
            'slug' => 'legacy-'.uniqid(),
            'status' => 'active',
        ]);
        OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($user);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/settings/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Profile')
                ->where('authorization.recordScope', 'organization')
                ->where('authorization.permissions', fn ($permissions) => collect($permissions)->contains('leads.delete')));
    }

    public function test_authorization_context_follows_workspace_switching(): void
    {
        $user = User::factory()->create();
        $first = $this->authenticateWithActiveOrganization($user);
        $adminMembership = $this->membershipOf($user, $first);

        $secondUserOrganization = $this->createActiveOrganizationFor($user);
        $secondMembership = $this->membershipOf($user, $secondUserOrganization);
        $authorizer = app(AuthorizationService::class);
        $authorizer->assignRoles($secondMembership, [
            Role::query()->where('organization_id', $secondUserOrganization->id)
                ->where('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG)
                ->firstOrFail(),
        ], sync: true);

        $firstContext = $authorizer->contextFor($adminMembership);
        $secondContext = $authorizer->contextFor($secondMembership);

        $this->assertContains('organization.settings.manage', $firstContext['permissions']);
        $this->assertNotContains('organization.settings.manage', $secondContext['permissions']);
        $this->assertSame('organization', $firstContext['recordScope']);
        $this->assertSame('own', $secondContext['recordScope']);
    }

    public function test_platform_super_admin_grant_command_is_audited_and_revocable(): void
    {
        $user = User::factory()->create(['email' => 'root@example.com']);

        $this->artisan('platform:grant-super-admin', ['email' => 'root@example.com'])
            ->assertExitCode(0);

        $this->assertTrue(app(AuthorizationService::class)->isPlatformSuperAdmin($user->fresh()));
        $this->assertTrue(app(AuthorizationService::class)->userCanPlatform($user->fresh(), 'platform.organizations.manage'));
        $this->assertDatabaseHas('platform_audit_logs', [
            'actor_user_id' => $user->id,
            'event_key' => 'platform.super_admin.granted',
        ]);

        $this->artisan('platform:grant-super-admin', ['email' => 'root@example.com', '--revoke' => true])
            ->assertExitCode(0);

        $this->assertFalse(app(AuthorizationService::class)->isPlatformSuperAdmin($user->fresh()));
        $this->assertDatabaseHas('platform_audit_logs', [
            'actor_user_id' => $user->id,
            'event_key' => 'platform.super_admin.revoked',
        ]);
    }

    public function test_platform_permissions_cannot_be_attached_to_organization_roles(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $role = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG)
            ->firstOrFail();
        $platformPermission = Permission::query()->where('scope', 'platform')->firstOrFail();

        $this->expectException(QueryException::class);

        DB::table('role_permissions')->insert([
            'organization_id' => $organization->id,
            'role_id' => $role->id,
            'permission_id' => $platformPermission->id,
            'permission_scope' => 'organization',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_organization_admin_is_not_automatically_platform_super_admin(): void
    {
        $user = User::factory()->create();
        $this->authenticateWithActiveOrganization($user);

        DB::table('platform_user_roles')->where('user_id', $user->id)->delete();

        $this->assertFalse(app(AuthorizationService::class)->isPlatformSuperAdmin($user->fresh()));
    }

    private function membershipOf(User $user, Organization $organization): OrganizationMembership
    {
        return OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->firstOrFail();
    }

    private function createMembership(
        Organization $organization,
        User $user,
        ?string $roleSlug = null
    ): OrganizationMembership {
        $membership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        if ($roleSlug !== null) {
            $role = Role::query()
                ->where('organization_id', $organization->id)
                ->where('slug', $roleSlug)
                ->firstOrFail();

            app(AuthorizationService::class)->assignRoles($membership, [$role]);
        }

        return $membership;
    }
}
