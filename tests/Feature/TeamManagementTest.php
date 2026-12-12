<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\DefaultRoleProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_admin_can_create_update_and_delete_teams(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $this->membershipOf($user, $organization);

        $this->get('/settings/teams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Teams')
                ->where('teams', []));

        $this->post('/settings/teams', [
            'name' => 'Sales',
            'description' => 'Revenue team',
            'manager_membership_id' => $membership->id,
        ])->assertRedirect(route('settings.teams'));

        $team = Team::query()->where('organization_id', $organization->id)->where('name', 'Sales')->firstOrFail();
        $this->assertSame('active', $team->status);
        $this->assertSame($membership->id, (int) $team->manager_membership_id);

        $this->put("/settings/teams/{$team->id}", [
            'name' => 'Sales & Growth',
            'description' => 'Updated description',
            'manager_membership_id' => null,
        ])->assertRedirect(route('settings.teams'));

        $team->refresh();
        $this->assertSame('Sales & Growth', $team->name);
        $this->assertNull($team->manager_membership_id);

        $this->delete("/settings/teams/{$team->id}")
            ->assertRedirect(route('settings.teams'));

        $this->assertTrue($team->fresh()->trashed());
        $this->assertFalse(Team::query()->whereKey($team->id)->exists());
    }

    public function test_admin_can_add_and_remove_team_members(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $adminMembership = $this->membershipOf($user, $organization);

        $memberUser = User::factory()->create();
        $memberMembership = $this->createMembership($organization, $memberUser);

        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Delivery',
            'slug' => 'delivery-'.uniqid(),
            'status' => 'active',
            'manager_membership_id' => $memberMembership->id,
            'created_by_membership_id' => $adminMembership->id,
        ]);

        $this->post("/settings/teams/{$team->id}/members", [
            'membership_id' => $memberMembership->id,
        ])->assertRedirect(route('settings.teams'));

        $this->assertDatabaseHas('team_memberships', [
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $memberMembership->id,
        ]);

        $this->post("/settings/teams/{$team->id}/members", [
            'membership_id' => $memberMembership->id,
        ])->assertSessionHasErrors('membership_id');

        $this->delete("/settings/teams/{$team->id}/members/{$memberMembership->id}")
            ->assertRedirect(route('settings.teams'));

        $this->assertDatabaseMissing('team_memberships', [
            'team_id' => $team->id,
            'organization_membership_id' => $memberMembership->id,
        ]);
        $this->assertNull($team->fresh()->manager_membership_id);
    }

    public function test_foreign_organization_membership_is_rejected(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $foreignUser = User::factory()->create();
        $foreignOrganization = $this->createActiveOrganizationFor($foreignUser);
        $foreignMembership = $this->membershipOf($foreignUser, $foreignOrganization);

        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Local Team',
            'slug' => 'local-'.uniqid(),
            'status' => 'active',
            'created_by_membership_id' => $this->membershipOf($user, $organization)->id,
        ]);

        $this->post("/settings/teams/{$team->id}/members", [
            'membership_id' => $foreignMembership->id,
        ])->assertSessionHasErrors('membership_id');

        $this->post('/settings/teams', [
            'name' => 'Bad Manager Team',
            'manager_membership_id' => $foreignMembership->id,
        ])->assertSessionHasErrors('manager_membership_id');

        $this->assertDatabaseMissing('team_memberships', [
            'organization_membership_id' => $foreignMembership->id,
        ]);
    }

    public function test_team_member_can_view_but_not_manage_teams(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $memberUser = User::factory()->create();
        $memberMembership = $this->createMembership($organization, $memberUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        // Team Member holds no teams.view by default.
        $this->get('/settings/teams')->assertForbidden();

        // A custom role with teams.view (but no manage) can view only.
        $this->actingAs($user);
        $this->withSession(['active_organization_id' => $organization->id]);
        $this->post('/settings/roles', [
            'name' => 'Team Viewer',
            'record_scope' => 'own',
            'permissions' => ['dashboard.view', 'teams.view'],
        ])->assertRedirect(route('settings.roles'));

        $viewerRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', 'team-viewer')
            ->firstOrFail();
        app(AuthorizationService::class)->assignRoles($memberMembership, [$viewerRole]);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/settings/teams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Teams')
                ->where('canManage', false));

        $this->post('/settings/teams', ['name' => 'Unauthorized'])->assertForbidden();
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
