<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\DefaultRoleProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_admin_can_invite_and_resend_rotates_token_and_revoke_works(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $this->post('/settings/members/invite', ['email' => 'NewPerson@Example.com'])
            ->assertRedirect(route('settings.members'));

        $invitation = OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->firstOrFail();
        $this->assertSame('newperson@example.com', $invitation->email);
        $this->assertSame('pending', $invitation->status);
        $this->assertSame(64, strlen($invitation->token_hash));
        $firstHash = $invitation->token_hash;

        $this->post('/settings/members/invite', ['email' => 'newperson@example.com'])
            ->assertSessionHasErrors('email');

        $this->post("/settings/members/invitations/{$invitation->id}/resend")
            ->assertRedirect(route('settings.members'));

        $invitation->refresh();
        $this->assertNotSame($firstHash, $invitation->token_hash);
        $this->assertSame('pending', $invitation->status);

        $this->post("/settings/members/invitations/{$invitation->id}/revoke")
            ->assertRedirect(route('settings.members'));

        $invitation->refresh();
        $this->assertSame('revoked', $invitation->status);
        $this->assertNotNull($invitation->revoked_at);
    }

    public function test_invitation_acceptance_creates_membership_with_team_member_role(): void
    {
        $admin = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($admin);
        $adminMembership = $this->membershipOf($admin, $organization);

        $invitedUser = User::factory()->create([
            'email' => 'invited@example.com',
        ]);

        $invitation = $this->makeInvitation($organization, $adminMembership, 'invited@example.com', 'plain-token-abc');

        $this->actingAs($invitedUser);

        $this->post('/invitations/accept', ['token' => 'wrong-token'])
            ->assertSessionHasErrors('token');

        $this->post('/invitations/accept', ['token' => 'plain-token-abc'])
            ->assertRedirect('/');

        $membership = OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $invitedUser->id)
            ->firstOrFail();
        $this->assertSame('active', $membership->status);
        $this->assertTrue($membership->roles->contains('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG));

        $invitation->refresh();
        $this->assertSame('accepted', $invitation->status);
        $this->assertSame($membership->id, $invitation->accepted_by_membership_id);
    }

    public function test_invitation_acceptance_rejects_wrong_email_and_expired_tokens(): void
    {
        $admin = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($admin);
        $adminMembership = $this->membershipOf($admin, $organization);

        $otherUser = User::factory()->create(['email' => 'other@example.com']);
        $this->makeInvitation($organization, $adminMembership, 'target@example.com', 'target-token');

        $this->actingAs($otherUser);
        $this->post('/invitations/accept', ['token' => 'target-token'])
            ->assertSessionHasErrors('token');

        $expired = $this->makeInvitation(
            $organization,
            $adminMembership,
            'expired-target@example.com',
            'expired-token',
            now()->subDay(),
        );
        $expiredUser = User::factory()->create(['email' => 'expired-target@example.com']);

        $this->actingAs($expiredUser);
        $this->post('/invitations/accept', ['token' => 'expired-token'])
            ->assertSessionHasErrors('token');

        $this->assertSame('expired', $expired->fresh()->status);
        $this->assertFalse(OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $expiredUser->id)
            ->exists());
    }

    public function test_admin_can_assign_roles_and_deactivate_and_remove_members(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $adminMembership = $this->membershipOf($user, $organization);

        $memberUser = User::factory()->create();
        $memberMembership = $this->createMembership($organization, $memberUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);

        $managerRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::MANAGER_SLUG)
            ->firstOrFail();

        $this->put("/settings/members/{$memberMembership->id}/roles", [
            'role_ids' => [$managerRole->id],
        ])->assertRedirect(route('settings.members'));

        $this->assertTrue($memberMembership->fresh()->roles->contains($managerRole));

        $team = Team::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Ops',
            'slug' => 'ops-'.uniqid(),
            'status' => 'active',
            'created_by_membership_id' => $adminMembership->id,
        ]);
        DB::table('team_memberships')->insert([
            'organization_id' => $organization->id,
            'team_id' => $team->id,
            'organization_membership_id' => $memberMembership->id,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->patch("/settings/members/{$memberMembership->id}/status", ['status' => 'suspended'])
            ->assertRedirect(route('settings.members'));
        $this->assertSame('suspended', $memberMembership->fresh()->status);

        $this->patch("/settings/members/{$memberMembership->id}/status", ['status' => 'active'])
            ->assertRedirect(route('settings.members'));
        $this->assertSame('active', $memberMembership->fresh()->status);

        $this->delete("/settings/members/{$memberMembership->id}")
            ->assertRedirect(route('settings.members'));

        $member = $memberMembership->fresh();
        $this->assertSame('suspended', $member->status);
        $this->assertSame(0, $member->roles()->count());
        $this->assertFalse(DB::table('team_memberships')
            ->where('organization_membership_id', $memberMembership->id)
            ->exists());
    }

    public function test_last_organization_admin_cannot_be_demoted_suspended_or_removed(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $adminMembership = $this->membershipOf($user, $organization);

        $teamMemberRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG)
            ->firstOrFail();

        $this->put("/settings/members/{$adminMembership->id}/roles", [
            'role_ids' => [$teamMemberRole->id],
        ])->assertSessionHasErrors('membership');

        $this->patch("/settings/members/{$adminMembership->id}/status", ['status' => 'suspended'])
            ->assertSessionHasErrors('membership');

        $this->delete("/settings/members/{$adminMembership->id}")
            ->assertSessionHasErrors('membership');

        $this->assertTrue($adminMembership->fresh()->roles->contains('slug', DefaultRoleProvisioner::ADMIN_SLUG));
        $this->assertSame('active', $adminMembership->fresh()->status);
    }

    public function test_unauthorized_member_cannot_change_roles_or_escalate(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        // Manager lacks members.manage entirely.
        $managerUser = User::factory()->create();
        $managerMembership = $this->createMembership($organization, $managerUser, DefaultRoleProvisioner::MANAGER_SLUG);
        $targetUser = User::factory()->create();
        $targetMembership = $this->createMembership($organization, $targetUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);
        $adminRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
            ->firstOrFail();

        $this->actingAs($managerUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->put("/settings/members/{$targetMembership->id}/roles", [
            'role_ids' => [$adminRole->id],
        ])->assertForbidden();

        $this->assertTrue($targetMembership->fresh()->roles->contains('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG));
        $this->assertNotNull($managerMembership);
    }

    public function test_limited_role_manager_cannot_assign_admin_role(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $this->post('/settings/roles', [
            'name' => 'Member Manager',
            'record_scope' => 'own',
            'permissions' => ['dashboard.view', 'members.view', 'members.manage'],
        ])->assertRedirect(route('settings.roles'));

        $role = Role::query()->where('organization_id', $organization->id)->where('slug', 'member-manager')->firstOrFail();
        $limitedUser = User::factory()->create();
        $limitedMembership = $this->createMembership($organization, $limitedUser);
        app(AuthorizationService::class)->assignRoles($limitedMembership, [$role]);

        $targetUser = User::factory()->create();
        $targetMembership = $this->createMembership($organization, $targetUser, DefaultRoleProvisioner::TEAM_MEMBER_SLUG);
        $adminRole = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::ADMIN_SLUG)
            ->firstOrFail();

        $this->actingAs($limitedUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->put("/settings/members/{$targetMembership->id}/roles", [
            'role_ids' => [$adminRole->id],
        ])->assertForbidden();

        $this->assertTrue($targetMembership->fresh()->roles->contains('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG));
    }

    public function test_invitation_is_tenant_scoped(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $foreignUser = User::factory()->create();
        $foreignOrganization = $this->createActiveOrganizationFor($foreignUser);
        $foreignMembership = $this->membershipOf($foreignUser, $foreignOrganization);

        $invitation = $this->makeInvitation($foreignOrganization, $foreignMembership, 'outsider@example.com', 'foreign-token');

        // The admin of organization A cannot resend/revoke org B invitations (404).
        $this->post("/settings/members/invitations/{$invitation->id}/resend")->assertNotFound();
        $this->post("/settings/members/invitations/{$invitation->id}/revoke")->assertNotFound();

        $invitation->refresh();
        $this->assertSame('pending', $invitation->status);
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

    private function makeInvitation(
        Organization $organization,
        OrganizationMembership $inviter,
        string $email,
        string $plainToken,
        mixed $expiresAt = null
    ): OrganizationInvitation {
        return OrganizationInvitation::query()->create([
            'organization_id' => $organization->id,
            'email' => $email,
            'token_hash' => hash('sha256', $plainToken),
            'invited_by_membership_id' => $inviter->id,
            'status' => 'pending',
            'expires_at' => $expiresAt ?? now()->addDays(7),
        ]);
    }
}
