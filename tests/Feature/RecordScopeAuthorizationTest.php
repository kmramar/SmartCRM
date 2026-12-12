<?php

namespace Tests\Feature;

use App\Models\Lead;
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

class RecordScopeAuthorizationTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_team_member_sees_only_own_leads_in_list_and_show(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);
        $adminMembership = $this->membershipOf($adminUser, $organization);

        $memberUser = User::factory()->create();
        $memberMembership = $this->createMembership($organization, $memberUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $ownLead = $this->createLead($organization, $memberMembership, ['full_name' => 'Own Lead']);
        $otherLead = $this->createLead($organization, $adminMembership, ['full_name' => 'Admin Lead']);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/leads')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leads/Index')
                ->has('leads.data', 1)
                ->where('leads.data.0.full_name', 'Own Lead')
                ->where('counts.total', 1));

        $this->get("/leads/{$ownLead->id}")->assertOk();
        $this->get("/leads/{$otherLead->id}")->assertNotFound();
    }

    public function test_team_member_cannot_update_or_delete_other_members_records(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);
        $adminMembership = $this->membershipOf($adminUser, $organization);
        $memberUser = User::factory()->create();
        $memberMembership = $this->createMembership($organization, $memberUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $otherLead = $this->createLead($organization, $adminMembership, ['full_name' => 'Protected Lead']);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->put("/leads/{$otherLead->id}", [
            'full_name' => 'Hijacked',
            'email' => 'hijack@example.com',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $memberMembership->id,
        ])->assertNotFound();

        // Team Member has no leads.delete permission, so module denial
        // (403) fires before the record-scope 404. Either way the
        // record stays untouched.
        $this->delete("/leads/{$otherLead->id}")->assertForbidden();

        $otherLead->refresh();
        $this->assertSame('Protected Lead', $otherLead->full_name);
        $this->assertNull($otherLead->deleted_at);
    }

    public function test_team_member_cannot_assign_records_to_other_members(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);
        $adminMembership = $this->membershipOf($adminUser, $organization);
        $memberUser = User::factory()->create();
        $memberMembership = $this->createMembership($organization, $memberUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        // Team Member has no leads.assign permission.
        $this->post('/leads', [
            'full_name' => 'Assigned Away',
            'email' => 'away@example.com',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $adminMembership->id,
        ])->assertForbidden();

        // Assigning to yourself is allowed without the assign permission.
        $this->post('/leads', [
            'full_name' => 'Assigned Self',
            'email' => 'self@example.com',
            'source' => 'Web',
            'status' => 'new',
            'owner_membership_id' => $memberMembership->id,
        ])->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('leads', [
            'organization_id' => $organization->id,
            'full_name' => 'Assigned Self',
            'owner_membership_id' => $memberMembership->id,
        ]);
        $this->assertDatabaseMissing('leads', ['full_name' => 'Assigned Away']);
    }

    public function test_manager_team_scope_includes_team_members_records_only(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);
        $adminMembership = $this->membershipOf($adminUser, $organization);

        $managerUser = User::factory()->create();
        $managerMembership = $this->createMembership($organization, $managerUser, DefaultRoleProvisioner::MANAGER_SLUG);

        $teammateUser = User::factory()->create();
        $teammateMembership = $this->createMembership($organization, $teammateUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $outsiderUser = User::factory()->create();
        $outsiderMembership = $this->createMembership($organization, $outsiderUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Alpha',
            'slug' => 'alpha-'.uniqid(),
            'status' => 'active',
            'created_by_membership_id' => $adminMembership->id,
        ]);

        foreach ([$managerMembership, $teammateMembership] as $member) {
            DB::table('team_memberships')->insert([
                'organization_id' => $organization->id,
                'team_id' => $team->id,
                'organization_membership_id' => $member->id,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $teamLead = $this->createLead($organization, $teammateMembership, ['full_name' => 'Team Lead']);
        $outsiderLead = $this->createLead($organization, $outsiderMembership, ['full_name' => 'Outsider Lead']);

        $this->actingAs($managerUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get("/leads/{$teamLead->id}")->assertOk();
        $this->get("/leads/{$outsiderLead->id}")->assertNotFound();

        $this->get('/leads')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 1)
                ->where('leads.data.0.full_name', 'Team Lead'));
    }

    public function test_module_permission_denial_blocks_index_entirely(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);

        $this->post('/settings/roles', [
            'name' => 'Dashboard Only',
            'record_scope' => 'organization',
            'permissions' => ['dashboard.view'],
        ])->assertRedirect(route('settings.roles'));

        $role = Role::query()->where('organization_id', $organization->id)->where('slug', 'dashboard-only')->firstOrFail();
        $limitedUser = User::factory()->create();
        $limitedMembership = $this->createMembership($organization, $limitedUser);
        app(AuthorizationService::class)->assignRoles($limitedMembership, [$role]);

        $this->actingAs($limitedUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/')->assertOk();
        $this->get('/leads')->assertForbidden();
        $this->get('/reports')->assertForbidden();
        $this->get('/tasks')->assertForbidden();
    }

    public function test_cross_tenant_record_access_returns_404_for_admin(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);
        $adminMembership = $this->membershipOf($adminUser, $organization);

        $foreignUser = User::factory()->create();
        $foreignOrganization = $this->createActiveOrganizationFor($foreignUser);
        $foreignMembership = $this->membershipOf($foreignUser, $foreignOrganization);
        $foreignLead = $this->createLead($foreignOrganization, $foreignMembership, ['full_name' => 'Foreign Lead']);

        $ownLead = $this->createLead($organization, $adminMembership, ['full_name' => 'Own Lead']);

        $this->get("/leads/{$foreignLead->id}")->assertNotFound();
        $this->delete("/leads/{$foreignLead->id}")->assertNotFound();
        $this->get("/leads/{$ownLead->id}")->assertOk();
    }

    public function test_admin_organization_scope_sees_all_records(): void
    {
        $adminUser = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($adminUser);
        $adminMembership = $this->membershipOf($adminUser, $organization);
        $otherUser = User::factory()->create();
        $otherMembership = $this->createMembership($organization, $otherUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $lead = $this->createLead($organization, $otherMembership, ['full_name' => 'Member Lead']);

        $this->get("/leads/{$lead->id}")->assertOk();
        $this->put("/leads/{$lead->id}", [
            'full_name' => 'Member Lead Updated',
            'email' => 'updated@example.com',
            'source' => 'Web',
            'status' => 'contacted',
            'owner_membership_id' => $otherMembership->id,
        ])->assertRedirect(route('leads.index'));

        $this->assertSame('Member Lead Updated', $lead->fresh()->full_name);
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

    private function createLead(Organization $organization, OrganizationMembership $owner, array $attributes = []): Lead
    {
        return Lead::query()->create([
            'organization_id' => $organization->id,
            'created_by_membership_id' => $owner->id,
            'owner_membership_id' => $owner->id,
            'full_name' => $attributes['full_name'] ?? 'Test Lead',
            'email' => $attributes['email'] ?? 'lead-'.uniqid().'@example.com',
            'source' => $attributes['source'] ?? 'Web',
            'status' => $attributes['status'] ?? 'new',
        ]);
    }
}
