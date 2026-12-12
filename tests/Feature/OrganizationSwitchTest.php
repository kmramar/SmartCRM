<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesActiveOrganizationContext;
use Tests\TestCase;

class OrganizationSwitchTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesActiveOrganizationContext;

    public function test_guest_cannot_switch_organizations(): void
    {
        $this->post('/organizations/switch', ['organization_id' => 1])
            ->assertRedirect('/login');
    }

    public function test_authenticated_user_can_switch_to_another_active_member_organization(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);
        $targetOrganization = $this->createActiveOrganizationFor($user);

        $this->from('/')
            ->post('/organizations/switch', [
                'organization_id' => $targetOrganization->id,
            ])
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Active organization changed successfully.');

        $this->assertSame($targetOrganization->id, session('active_organization_id'));
        $this->assertNotSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_user_cannot_switch_to_an_organization_they_do_not_belong_to(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);
        $targetOrganization = $this->organizationWithoutMembership();

        $this->post('/organizations/switch', [
            'organization_id' => $targetOrganization->id,
        ])->assertForbidden();

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_user_cannot_switch_to_an_organization_with_inactive_membership(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);
        $targetOrganization = $this->createActiveOrganizationFor($user);

        OrganizationMembership::query()
            ->where('organization_id', $targetOrganization->id)
            ->where('user_id', $user->id)
            ->update(['status' => 'inactive']);

        $this->post('/organizations/switch', [
            'organization_id' => $targetOrganization->id,
        ])->assertForbidden();

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_user_cannot_switch_to_a_suspended_organization(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);
        $targetOrganization = $this->createActiveOrganizationFor($user);
        $targetOrganization->update(['status' => 'suspended']);

        $this->post('/organizations/switch', [
            'organization_id' => $targetOrganization->id,
        ])->assertForbidden();

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_user_cannot_switch_to_a_soft_deleted_organization(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);
        $targetOrganization = $this->createActiveOrganizationFor($user);
        $targetOrganization->delete();

        $this->post('/organizations/switch', [
            'organization_id' => $targetOrganization->id,
        ])->assertForbidden();

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_invalid_identifier_is_rejected_without_changing_the_active_organization(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);

        $this->from('/')
            ->post('/organizations/switch', [
                'organization_id' => 'not-an-id',
            ])
            ->assertRedirect('/')
            ->assertSessionHasErrors(['organization_id']);

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_unknown_organization_is_rejected_without_changing_the_active_organization(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);

        $this->post('/organizations/switch', [
            'organization_id' => PHP_INT_MAX,
        ])->assertForbidden();

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    public function test_unexpected_fields_are_rejected_without_changing_the_active_organization(): void
    {
        $user = User::factory()->create();
        $currentOrganization = $this->authenticateWithActiveOrganization($user);
        $targetOrganization = $this->createActiveOrganizationFor($user);

        $this->from('/')
            ->post('/organizations/switch', [
                'organization_id' => $targetOrganization->id,
                'status' => 'suspended',
            ])
            ->assertRedirect('/')
            ->assertSessionHasErrors(['organization_id']);

        $this->assertSame($currentOrganization->id, session('active_organization_id'));
    }

    private function organizationWithoutMembership(): Organization
    {
        return Organization::query()->create([
            'name' => 'Unauthorized Workspace',
            'slug' => 'unauthorized-'.Str::uuid(),
            'status' => 'active',
        ]);
    }
}
