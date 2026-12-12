<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class DashboardLogoutTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesActiveOrganizationContext;

    public function test_guest_is_redirected_to_login_from_dashboard(): void
    {
        $this->get('/')
            ->assertRedirect('/login');
    }

    public function test_authenticated_user_can_access_dashboard(): void
    {
        $user = User::factory()->create();

        $this->authenticateWithActiveOrganization($user);

        $this
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard'));
    }

    public function test_authenticated_user_can_logout_and_is_redirected_to_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/login')
            ->assertSessionHas('success', 'You have been signed out.');

        $this->assertGuest();
    }

    public function test_guest_cannot_post_logout(): void
    {
        $this->post('/logout')
            ->assertRedirect('/login');
    }

    public function test_logout_invalidates_session_and_prevents_reusing_it(): void
    {
        $user = User::factory()->create();
        $organization = $this->createActiveOrganizationFor($user);

        $this->actingAs($user)
            ->withSession([
                'logout_marker' => 'present',
                'active_organization_id' => $organization->id,
            ])
            ->get('/')
            ->assertOk();

        $this->post('/logout')
            ->assertRedirect('/login')
            ->assertSessionMissing('logout_marker');

        $this->assertGuest();

        $this->get('/')
            ->assertRedirect('/login');
    }
}
