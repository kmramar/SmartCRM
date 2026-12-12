<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class ContactPageTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    public function test_guest_is_redirected_to_login_from_contacts(): void
    {
        $this->get('/contacts')
            ->assertRedirect('/login');
    }

    public function test_authenticated_user_can_open_the_contacts_page(): void
    {
        $user = User::factory()->create();

        $this->authenticateWithActiveOrganization($user);

        $this
            ->get('/contacts')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Contacts/Index'));
    }

    public function test_authenticated_user_can_open_the_companies_route_directly(): void
    {
        $user = User::factory()->create();

        $this->authenticateWithActiveOrganization($user);

        $this->get(route('companies.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Contacts/Index')
                ->where('activeTab', 'companies')
                ->has('companies.data')
                ->has('contacts.data'));
    }
}
