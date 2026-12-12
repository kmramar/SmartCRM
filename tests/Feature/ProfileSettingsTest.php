<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_user_can_update_own_name_and_email(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);
        $this->authenticateWithActiveOrganization($user);

        $this->get('/settings/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Profile')
                ->where('user.name', 'Old Name')
                ->where('user.email', 'old@example.com'));

        $this->put('/settings/profile', [
            'name' => 'New Name',
            'email' => 'new-address@example.com',
        ])->assertRedirect(route('settings.profile'));

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('new-address@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_must_remain_unique(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['email' => 'taken@example.com']);
        $this->authenticateWithActiveOrganization($user);

        $this->put('/settings/profile', [
            'name' => $user->name,
            'email' => 'taken@example.com',
        ])->assertSessionHasErrors('email');
    }

    public function test_profile_update_cannot_modify_another_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create([
            'name' => 'Victim',
            'email' => 'victim@example.com',
        ]);
        $this->authenticateWithActiveOrganization($user);
        $originalHash = $other->password;

        $this->put('/settings/profile', [
            'id' => $other->id,
            'user_id' => $other->id,
            'name' => 'Hijacked',
            'email' => 'hijacked@example.com',
        ])->assertRedirect(route('settings.profile'));

        $other->refresh();
        $this->assertSame('Victim', $other->name);
        $this->assertSame('victim@example.com', $other->email);
        $this->assertSame($originalHash, $other->password);
    }

    public function test_user_can_change_password_with_current_password(): void
    {
        $user = User::factory()->create();
        $this->authenticateWithActiveOrganization($user);
        $newPassword = 'Xk9$vQ2mZp7wL4nR8!';

        $this->put('/settings/account', [
            'current_password' => 'password',
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect(route('settings.account'));

        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_change_rejects_wrong_current_password_and_weak_passwords(): void
    {
        $user = User::factory()->create();
        $this->authenticateWithActiveOrganization($user);
        $originalHash = $user->password;

        $this->put('/settings/account', [
            'current_password' => 'not-the-password',
            'password' => 'Xk9$vQ2mZp7wL4nR8!',
            'password_confirmation' => 'Xk9$vQ2mZp7wL4nR8!',
        ])->assertSessionHasErrors('current_password');

        $this->put('/settings/account', [
            'current_password' => 'password',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ])->assertSessionHasErrors('password');

        $this->put('/settings/account', [
            'current_password' => 'password',
            'password' => 'Xk9$vQ2mZp7wL4nR8!',
            'password_confirmation' => 'mismatched-confirmation',
        ])->assertSessionHasErrors('password');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_account_page_renders(): void
    {
        $user = User::factory()->create();
        $this->authenticateWithActiveOrganization($user);

        $this->get('/settings/account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/Account'));
    }
}
