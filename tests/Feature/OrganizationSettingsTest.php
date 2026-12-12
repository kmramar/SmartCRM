<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\DefaultPipelineProvisioner;
use App\Services\DefaultRoleProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class OrganizationSettingsTest extends TestCase
{
    use CreatesActiveOrganizationContext;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('smartcrm_test', DB::connection()->getDatabaseName());
    }

    public function test_admin_can_update_name_timezone_and_default_currency(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $this->get('/settings/organization')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Organization')
                ->where('organization.name', $organization->name)
                ->where('settings.timezone', 'UTC')
                ->has('timezones')
                ->has('currencies'));

        $this->put('/settings/organization', [
            'name' => 'Renamed Workspace',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'INR',
        ])->assertRedirect(route('settings.organization'));

        $organization->refresh();
        $this->assertSame('Renamed Workspace', $organization->name);

        $settings = $organization->settings()->firstOrFail();
        $this->assertSame('Asia/Kolkata', $settings->timezone);
        $this->assertSame('INR', $settings->default_currency);
    }

    public function test_invalid_timezone_and_currency_are_rejected(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $this->put('/settings/organization', [
            'name' => 'Workspace',
            'timezone' => 'Mars/Olympus',
            'default_currency' => 'INR',
        ])->assertSessionHasErrors('timezone');

        $this->put('/settings/organization', [
            'name' => 'Workspace',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'ZZZ',
        ])->assertSessionHasErrors('default_currency');

        $this->put('/settings/organization', [
            'name' => 'Workspace',
            'timezone' => 'Asia/Kolkata',
            'default_currency' => 'RUPEE',
        ])->assertSessionHasErrors('default_currency');

        $this->assertSame('UTC', $organization->settings()->value('timezone') ?? 'UTC');
    }

    public function test_team_member_cannot_change_organization_settings(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);

        $memberUser = User::factory()->create();
        OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $memberUser->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $membership = OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $memberUser->id)
            ->firstOrFail();
        $role = Role::query()
            ->where('organization_id', $organization->id)
            ->where('slug', DefaultRoleProvisioner::TEAM_MEMBER_SLUG)
            ->firstOrFail();
        app(AuthorizationService::class)->assignRoles($membership, [$role]);

        $this->actingAs($memberUser);
        $this->withSession(['active_organization_id' => $organization->id]);

        $this->get('/settings/organization')->assertForbidden();
        $this->put('/settings/organization', [
            'name' => 'Hijacked Workspace',
            'timezone' => 'UTC',
            'default_currency' => 'USD',
        ])->assertForbidden();

        $this->assertNotSame('Hijacked Workspace', $organization->fresh()->name);
    }

    public function test_changing_default_currency_does_not_rewrite_existing_deals(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $pipeline = app(DefaultPipelineProvisioner::class)->provision($organization, $membership);
        $stage = $pipeline->stages()->orderBy('sort_order')->firstOrFail();
        $company = Company::query()->create([
            'organization_id' => $organization->id,
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'name' => 'Euro Corp',
            'status' => 'active',
        ]);

        $contact = Contact::query()->create([
            'organization_id' => $organization->id,
            'owner_membership_id' => $membership->id,
            'created_by_membership_id' => $membership->id,
            'full_name' => 'Euro Contact',
            'email' => 'euro-contact-'.uniqid().'@example.com',
            'status' => 'active',
        ]);

        $contact->syncCompanyAssociations([
            ['company_id' => $company->id, 'relationship_title' => null, 'is_primary' => true],
        ]);

        $deal = Deal::query()->create([
            'organization_id' => $organization->id,
            'company_id' => $company->id,
            'primary_contact_id' => $contact->id,
            'created_by_membership_id' => $membership->id,
            'owner_membership_id' => $membership->id,
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'name' => 'Euro Deal',
            'amount' => '1000.0000',
            'currency' => 'EUR',
            'priority' => 'medium',
        ]);

        $this->put('/settings/organization', [
            'name' => $organization->name,
            'timezone' => 'Europe/London',
            'default_currency' => 'USD',
        ])->assertRedirect(route('settings.organization'));

        $this->assertSame('USD', $organization->settings()->firstOrFail()->default_currency);
        $this->assertSame('EUR', $deal->fresh()->currency);
    }
}
