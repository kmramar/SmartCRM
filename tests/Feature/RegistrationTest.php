<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_registration_creates_a_user_and_redirects_to_login_with_success(): void
    {
        $response = $this->post('/register', $this->validRegistrationData());

        $response->assertRedirect('/login')
            ->assertSessionHas(
                'success',
                'Your account was created successfully. You can now sign in.'
            );

        $this->assertDatabaseHas('users', [
            'name' => 'Taylor Morgan',
            'email' => 'taylor.morgan@example.test',
        ]);

        $user = User::where('email', 'taylor.morgan@example.test')->firstOrFail();
        $this->assertNotSame('Secure#Pass123', $user->password);
        $this->assertTrue(Hash::check('Secure#Pass123', $user->password));
        $this->assertGuest();
    }

    public function test_registration_rejects_a_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'existing@example.test',
        ]);

        $this->from('/register')
            ->post('/register', $this->validRegistrationData([
                'email' => 'existing@example.test',
            ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email']);
    }

    public function test_registration_rejects_an_invalid_email(): void
    {
        $this->from('/register')
            ->post('/register', $this->validRegistrationData([
                'email' => 'not-an-email',
            ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email']);
    }

    public function test_registration_requires_name_email_password_and_confirmation(): void
    {
        $this->from('/register')
            ->post('/register', [])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_registration_rejects_a_password_confirmation_mismatch(): void
    {
        $this->from('/register')
            ->post('/register', $this->validRegistrationData([
                'password_confirmation' => 'Different#Pass123',
            ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['password']);
    }

    public function test_registration_enforces_password_strength_rules(): void
    {
        $this->from('/register')
            ->post('/register', $this->validRegistrationData([
                'password' => 'weakpassword123',
                'password_confirmation' => 'weakpassword123',
            ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['password']);
    }

    public function test_registration_ignores_privileged_and_tenant_fields(): void
    {
        $this->post('/register', $this->validRegistrationData([
            'role' => 'super-admin',
            'organization_id' => 999,
            'is_admin' => true,
        ]))->assertRedirect('/login');

        $user = User::where('email', 'taylor.morgan@example.test')->firstOrFail();

        $this->assertFalse($user->memberships()->exists());
        $this->assertArrayNotHasKey('role', $user->getAttributes());
        $this->assertArrayNotHasKey('organization_id', $user->getAttributes());
        $this->assertArrayNotHasKey('is_admin', $user->getAttributes());
        $this->assertGuest();
    }

    private function validRegistrationData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Taylor Morgan',
            'email' => 'taylor.morgan@example.test',
            'password' => 'Secure#Pass123',
            'password_confirmation' => 'Secure#Pass123',
        ], $overrides);
    }
}
