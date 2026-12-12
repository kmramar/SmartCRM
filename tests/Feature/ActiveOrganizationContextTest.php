<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveActiveOrganization;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class ActiveOrganizationContextTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesActiveOrganizationContext;

    public function test_valid_membership_resolves_context_and_shares_only_allowlisted_data(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()->where('organization_id', $organization->id)->firstOrFail();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('tenantContext.organization.id', $organization->id)
                ->where('tenantContext.organization.name', $organization->name)
                ->where('tenantContext.organization.slug', $organization->slug)
                ->where('tenantContext.membership.id', $membership->id)
                ->where('tenantContext.membership.status', 'active')
                ->where('tenantContext.organizations.0.id', $organization->id)
                ->where('tenantContext.organizations.0.name', $organization->name)
                ->missing('tenantContext.membership.user_id')
                ->etc());
    }

    public function test_shared_workspace_list_only_contains_active_memberships_in_active_organizations(): void
    {
        $user = User::factory()->create();
        $activeOrganization = $this->authenticateWithActiveOrganization($user);

        $inactiveMembershipOrganization = $this->createActiveOrganizationFor($user);
        $user->memberships()
            ->where('organization_id', $inactiveMembershipOrganization->id)
            ->update(['status' => 'inactive']);

        $suspendedOrganization = $this->createActiveOrganizationFor($user);
        $suspendedOrganization->update(['status' => 'suspended']);

        $deletedOrganization = $this->createActiveOrganizationFor($user);
        $deletedOrganization->delete();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tenantContext.organizations', [[
                    'id' => $activeOrganization->id,
                    'name' => $activeOrganization->name,
                    'slug' => $activeOrganization->slug,
                ]]));
    }

    public function test_resolved_context_is_available_to_controllers_on_request_attributes(): void
    {
        $user = User::factory()->create();
        $organization = $this->authenticateWithActiveOrganization($user);
        $membership = $user->memberships()->where('organization_id', $organization->id)->firstOrFail();

        Route::middleware(['web', 'auth', 'active.organization'])
            ->get('/__test/active-organization-context', function (Request $request) {
                return response()->json([
                    'organization_id' => $request->attributes
                        ->get(ResolveActiveOrganization::ORGANIZATION_ATTRIBUTE)->id,
                    'membership_id' => $request->attributes
                        ->get(ResolveActiveOrganization::MEMBERSHIP_ATTRIBUTE)->id,
                ]);
            });

        $this->getJson('/__test/active-organization-context')
            ->assertOk()
            ->assertExactJson([
                'organization_id' => $organization->id,
                'membership_id' => $membership->id,
            ]);
    }

    public function test_missing_session_selection_redirects_to_explicit_organization_selection(): void
    {
        $user = User::factory()->create();
        $organization = $this->createActiveOrganizationFor($user);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');

        $this->get('/organizations/select')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Select')
                ->where('organizations.0.id', $organization->id)
                ->where('organizations.0.name', $organization->name));
    }

    public function test_user_without_any_membership_is_redirected_to_onboarding(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect('/organizations/create')
            ->assertSessionMissing('active_organization_id');
    }

    public function test_organization_selection_only_lists_active_memberships_in_active_organizations(): void
    {
        $user = User::factory()->create();
        $availableOrganization = $this->createActiveOrganizationFor($user);

        $inactiveMembershipOrganization = $this->createActiveOrganizationFor($user);
        $user->memberships()
            ->where('organization_id', $inactiveMembershipOrganization->id)
            ->update(['status' => 'inactive']);

        $suspendedOrganization = $this->createActiveOrganizationFor($user);
        $suspendedOrganization->update(['status' => 'suspended']);

        $deletedOrganization = $this->createActiveOrganizationFor($user);
        $deletedOrganization->delete();

        $this->actingAs($user)
            ->get('/organizations/select')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Organizations/Select')
                ->has('organizations', 1)
                ->where('organizations.0.id', $availableOrganization->id));
    }

    public function test_malformed_session_selection_is_cleared_and_redirects_to_selection(): void
    {
        $user = User::factory()->create();
        $this->createActiveOrganizationFor($user);

        $this->actingAs($user)
            ->withSession(['active_organization_id' => 'not-an-organization-id'])
            ->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');
    }

    public function test_inactive_membership_is_cleared_and_redirects_to_selection(): void
    {
        $user = User::factory()->create();
        $organization = $this->createActiveOrganizationFor($user);
        $user->memberships()->where('organization_id', $organization->id)
            ->update(['status' => 'inactive']);

        $this->actingAs($user)
            ->withSession(['active_organization_id' => $organization->id])
            ->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');
    }

    public function test_suspended_organization_is_cleared_and_redirects_to_selection(): void
    {
        $user = User::factory()->create();
        $organization = $this->createActiveOrganizationFor($user);
        $organization->update(['status' => 'suspended']);

        $this->actingAs($user)
            ->withSession(['active_organization_id' => $organization->id])
            ->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');
    }

    public function test_soft_deleted_organization_is_cleared_and_redirects_to_selection(): void
    {
        $user = User::factory()->create();
        $organization = $this->createActiveOrganizationFor($user);
        $organization->delete();

        $this->actingAs($user)
            ->withSession(['active_organization_id' => $organization->id])
            ->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');
    }

    public function test_unauthorized_session_selection_is_cleared_without_switching(): void
    {
        $user = User::factory()->create();
        $ownOrganization = $this->createActiveOrganizationFor($user);
        $foreignOrganization = Organization::query()->create([
            'name' => 'Another Tenant',
            'slug' => 'another-tenant-'.Str::uuid(),
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->withSession(['active_organization_id' => $foreignOrganization->id])
            ->get('/')
            ->assertRedirect('/organizations/select')
            ->assertSessionMissing('active_organization_id');

        $this->assertDatabaseHas('organization_memberships', [
            'organization_id' => $ownOrganization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
    }
}
