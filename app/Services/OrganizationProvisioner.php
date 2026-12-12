<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class OrganizationProvisioner
{
    private DefaultRoleProvisioner $roleProvisioner;

    public function __construct(?DefaultRoleProvisioner $roleProvisioner = null)
    {
        $this->roleProvisioner = $roleProvisioner ?? app(DefaultRoleProvisioner::class);
    }

    public function provision(
        string $name,
        string $slug,
        Authenticatable $creator,
        DefaultPipelineProvisioner $pipelineProvisioner
    ): Organization {
        return DB::transaction(function () use (
            $name,
            $slug,
            $creator,
            $pipelineProvisioner
        ): Organization {
            $organization = Organization::query()->create([
                'name' => $name,
                'slug' => $slug,
                'status' => 'active',
            ]);

            $organization->settings()->create([
                'timezone' => 'UTC',
            ]);

            $this->createCreatorMembership($organization, $creator);
            $creatorMembership = OrganizationMembership::query()
                ->where('organization_id', $organization->getKey())
                ->where('user_id', $creator->getAuthIdentifier())
                ->firstOrFail();
            $pipelineProvisioner->provision($organization, $creatorMembership);
            $this->roleProvisioner->provision($organization, $creatorMembership);

            return $organization;
        });
    }

    protected function createCreatorMembership(
        Organization $organization,
        Authenticatable $creator
    ): void {
        $organization->memberships()->create([
            'user_id' => $creator->getAuthIdentifier(),
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }
}
