<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class DealsPageTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesActiveOrganizationContext;

    public function test_guest_is_redirected_to_login_from_deals(): void
    {
        $this->get('/deals')
            ->assertRedirect('/login');
    }

    public function test_authenticated_user_can_open_the_deals_page(): void
    {
        $user = User::factory()->create();

        $this->authenticateWithActiveOrganization($user);

        $this
            ->get('/deals')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Deals/Index'));
    }
}
