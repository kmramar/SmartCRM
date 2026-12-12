<?php

namespace Tests\Concerns;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Services\DefaultRoleProvisioner;
use Illuminate\Support\Str;

trait CreatesActiveOrganizationContext
{
    protected function createActiveOrganizationFor(User $user): Organization
    {
        $organization = Organization::query()->create([
            'name' => 'Workspace '.$user->id,
            'slug' => 'workspace-'.Str::uuid(),
            'status' => 'active',
        ]);

        $membership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        // Mirror real organization provisioning: the creator becomes
        // Organization Admin with default roles provisioned.
        app(DefaultRoleProvisioner::class)->provision($organization, $membership);

        return $organization;
    }

    protected function authenticateWithActiveOrganization(User $user): Organization
    {
        $this->actingAs($user);
        $organization = $this->createActiveOrganizationFor($user);
        $this->withSession(['active_organization_id' => $organization->id]);

        return $organization;
    }
}
