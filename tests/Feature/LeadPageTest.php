<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class LeadPageTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesActiveOrganizationContext;

    public function test_guest_is_redirected_to_login_from_leads(): void
    {
        $this->get('/leads')
            ->assertRedirect('/login');
    }

    public function test_authenticated_user_can_open_the_leads_page(): void
    {
        $user = User::factory()->create();

        $this->authenticateWithActiveOrganization($user);

        $this
            ->get('/leads')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Leads/Index'));
    }
}
