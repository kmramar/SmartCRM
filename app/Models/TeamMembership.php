<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use InvalidArgumentException;

class TeamMembership extends Pivot
{
    protected $table = 'team_memberships';

    protected static function booted(): void
    {
        static::saving(function (self $teamMembership): void {
            if (! $teamMembership->team_id || ! $teamMembership->organization_membership_id) {
                throw new InvalidArgumentException(
                    'A team and organization membership are required.'
                );
            }

            $team = Team::withTrashed()->findOrFail($teamMembership->team_id);
            $membership = OrganizationMembership::query()
                ->findOrFail($teamMembership->organization_membership_id);

            if ((int) $team->organization_id !== (int) $membership->organization_id) {
                throw new InvalidArgumentException(
                    'The team and organization membership must belong to the same organization.'
                );
            }

            if (
                $teamMembership->organization_id !== null
                && (int) $teamMembership->organization_id !== (int) $team->organization_id
            ) {
                throw new InvalidArgumentException(
                    'The team membership organization must match its team.'
                );
            }

            $teamMembership->organization_id = $team->organization_id;
            $teamMembership->joined_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)
            ->where('teams.organization_id', $this->organization_id);
    }

    public function organizationMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(
            OrganizationMembership::class,
            'organization_membership_id'
        );

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }
}
