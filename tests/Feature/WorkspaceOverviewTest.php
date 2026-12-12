<?php

namespace Tests\Feature;

use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class WorkspaceOverviewTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_guest_is_redirected_to_login_from_workspace_overview(): void
    {
        $this->get('/workspace')->assertRedirect('/login');
    }

    public function test_overview_shows_real_member_and_invitation_counts(): void
    {
        $user = User::factory()->create(['name' => 'Overview Admin']);
        $organization = $this->authenticateWithActiveOrganization($user);
        $organization->settings()->create([
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'INR',
        ]);
        $adminMembership = $organization->memberships()->firstOrFail();

        $this->createMembership($organization);
        $this->createInvitation($organization, $adminMembership, expiresAt: now()->addDays(7));
        $this->createInvitation($organization, $adminMembership, expiresAt: now()->subDay());
        $this->createInvitation($organization, $adminMembership, status: 'revoked', expiresAt: now()->addDays(7));

        $foreign = $this->createActiveOrganizationFor(User::factory()->create());
        $foreignMembership = $foreign->memberships()->firstOrFail();
        $this->createInvitation($foreign, $foreignMembership, expiresAt: now()->addDays(7));

        $this->get('/workspace')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Workspace/Overview')
                ->where('organization.name', $organization->name)
                ->where('organization.timezone', 'Asia/Kolkata')
                ->where('organization.defaultCurrency', 'INR')
                ->where('organization.status', 'active')
                ->where('isActiveWorkspace', true)
                ->where('membersTotal', 2)
                ->where('pendingInvitations', 1)
                ->where('canManageOrganizationSettings', true));
    }

    public function test_overview_hides_counts_without_members_view_permission(): void
    {
        $admin = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($admin);

        $memberUser = User::factory()->create();
        OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $memberUser->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/workspace')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Workspace/Overview')
                ->where('organization.name', $organization->name)
                ->where('membersTotal', null)
                ->where('pendingInvitations', null)
                ->where('canManageOrganizationSettings', false));
    }

    public function test_dashboard_greeting_data_uses_authenticated_user_and_org_timezone(): void
    {
        $user = User::factory()->create(['name' => 'Greeting User']);
        $organization = $this->authenticateWithActiveOrganization($user);
        $organization->settings()->create([
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'INR',
        ]);

        $response = $this->get('/');
        $response->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame('Greeting User', $props['authUser']['name']);
        $this->assertSame($organization->name, $props['tenantContext']['organization']['name']);
        $this->assertSame('Asia/Kolkata', $props['tenantContext']['organization']['timezone']);
    }

    public function test_dashboard_greeting_timezone_falls_back_to_utc_when_unconfigured_or_invalid(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        // No settings row at all: server-side fallback is UTC (the
        // client treats that default as unconfigured, see greeting.js).
        $props = $this->get('/')->viewData('page')['props'];
        $this->assertSame('UTC', $props['tenantContext']['organization']['timezone']);

        $organization->settings()->create([
            'timezone' => 'Not/AZone',
            'default_currency' => 'USD',
        ]);

        $props = $this->get('/')->viewData('page')['props'];
        $this->assertSame('UTC', $props['tenantContext']['organization']['timezone']);
    }

    public function test_overview_follows_active_organization_after_switching(): void
    {
        $user = User::factory()->create();
        $firstOrganization = $this->authenticateWithActiveOrganization($user);
        $secondOrganization = $this->createActiveOrganizationFor($user);

        $this->get('/workspace')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('organization.id', $firstOrganization->id)
                ->where('organization.name', $firstOrganization->name));

        $this->withSession(['active_organization_id' => $secondOrganization->id]);

        $this->get('/workspace')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('organization.id', $secondOrganization->id)
                ->where('organization.name', $secondOrganization->name));
    }

    private function createMembership($organization): OrganizationMembership
    {
        return OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }

    private function createInvitation(
        $organization,
        OrganizationMembership $inviter,
        string $status = 'pending',
        $expiresAt = null,
    ): OrganizationInvitation {
        return OrganizationInvitation::query()->create([
            'organization_id' => $organization->id,
            'email' => 'invited-'.Str::uuid().'@example.com',
            'token_hash' => hash('sha256', Str::random(64)),
            'invited_by_membership_id' => $inviter->id,
            'status' => $status,
            'expires_at' => $expiresAt ?? now()->addDays(7),
            'revoked_at' => $status === 'revoked' ? now() : null,
        ]);
    }
}
