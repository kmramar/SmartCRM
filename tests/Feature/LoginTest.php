<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesActiveOrganizationContext;

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'login-success@example.test',
            'password' => 'correct-password',
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'correct-password',
            'remember' => true,
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_returns_guest_to_the_intended_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'login-intended@example.test',
            'password' => 'correct-password',
        ]);
        $organization = $this->createActiveOrganizationFor($user);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/')
            ->assertRedirect('/login');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk();
    }

    public function test_login_with_no_membership_reaches_organization_onboarding(): void
    {
        $user = User::factory()->create([
            'email' => 'login-onboarding@example.test',
            'password' => 'correct-password',
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ])->assertRedirect('/');

        $this->get('/')
            ->assertRedirect('/organizations/create');
    }

    public function test_login_with_memberships_but_no_active_selection_requires_explicit_selection(): void
    {
        $user = User::factory()->create([
            'email' => 'login-select@example.test',
            'password' => 'correct-password',
        ]);
        $organization = $this->createActiveOrganizationFor($user);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ])->assertRedirect('/');

        $this->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');

        $this->get('/organizations/select')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Select')
                ->where('organizations.0.id', $organization->id));
    }

    public function test_login_fails_with_an_incorrect_password(): void
    {
        $user = User::factory()->create([
            'email' => 'login-wrong-password@example.test',
        ]);

        $this->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'incorrect-password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'These credentials do not match our records.',
            ]);

        $this->assertGuest();
    }

    public function test_login_fails_with_an_unknown_email(): void
    {
        $this->from('/login')
            ->post('/login', [
                'email' => 'unknown@example.test',
                'password' => 'incorrect-password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'These credentials do not match our records.',
            ]);

        $this->assertGuest();
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->from('/login')
            ->post('/login', [])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_successful_login_regenerates_the_session_id(): void
    {
        $user = User::factory()->create([
            'email' => 'login-session@example.test',
            'password' => 'correct-password',
        ]);

        $this->get('/login');
        $originalSessionId = session()->getId();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ])->assertRedirect('/');

        $this->assertNotSame($originalSessionId, session()->getId());
        $this->assertAuthenticatedAs($user);
    }
}
