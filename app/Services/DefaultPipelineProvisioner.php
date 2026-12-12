<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Pipeline;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DefaultPipelineProvisioner
{
    private const NAME = 'Sales Pipeline';

    private const STAGES = [
        ['name' => 'New', 'sort_order' => 1, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Qualified', 'sort_order' => 2, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Proposal', 'sort_order' => 3, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Negotiation', 'sort_order' => 4, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Won', 'sort_order' => 5, 'is_won' => true, 'is_lost' => false],
        ['name' => 'Lost', 'sort_order' => 6, 'is_won' => false, 'is_lost' => true],
    ];

    public function provision(
        Organization $organization,
        OrganizationMembership $creatorMembership
    ): Pipeline {
        if (
            (int) $creatorMembership->organization_id !== (int) $organization->getKey()
            || $creatorMembership->status !== 'active'
        ) {
            throw new InvalidArgumentException(
                'Default pipeline creator must be an active member of the organization.'
            );
        }

        return DB::transaction(function () use ($organization, $creatorMembership): Pipeline {
            Organization::query()
                ->whereKey($organization->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $pipeline = Pipeline::query()
                ->where('organization_id', $organization->getKey())
                ->where('is_default', true)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($pipeline) {
                return $pipeline;
            }

            $pipeline = $organization->pipelines()->create([
                'name' => self::NAME,
                'is_default' => true,
                'is_active' => true,
                'created_by_membership_id' => $creatorMembership->getKey(),
            ]);

            $pipeline->stages()->createMany(array_map(
                fn (array $stage): array => [
                    ...$stage,
                    'probability' => null,
                ],
                self::STAGES
            ));

            return $pipeline;
        });
    }
}
