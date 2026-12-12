<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Team extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'slug',
        'description',
        'status',
        'manager_membership_id',
        'created_by_membership_id',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function managerMembership(): BelongsTo
    {
        return $this->belongsTo(
            OrganizationMembership::class,
            'manager_membership_id'
        )->where('organization_memberships.organization_id', $this->organization_id);
    }

    public function creatorMembership(): BelongsTo
    {
        return $this->belongsTo(
            OrganizationMembership::class,
            'created_by_membership_id'
        )->where('organization_memberships.organization_id', $this->organization_id);
    }

    public function teamMemberships(): HasMany
    {
        $relationship = $this->hasMany(TeamMembership::class);

        if ($this->organization_id !== null) {
            $relationship->where('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function memberships(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            OrganizationMembership::class,
            'team_memberships',
            'team_id',
            'organization_membership_id'
        )
            ->using(TeamMembership::class)
            ->withPivot(['organization_id', 'joined_at'])
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->withPivotValue('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes([
                'organization_id' => $this->organization_id,
                'team_id' => $this->getKey(),
            ]);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes([
                'organization_id' => $this->organization_id,
                'team_id' => $this->getKey(),
            ]);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes([
                'organization_id' => $this->organization_id,
                'team_id' => $this->getKey(),
            ]);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes([
                'organization_id' => $this->organization_id,
                'team_id' => $this->getKey(),
            ]);
    }
}
