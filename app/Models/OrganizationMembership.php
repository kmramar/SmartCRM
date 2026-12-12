<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationMembership extends Model
{
    protected $fillable = [
        'organization_id',
        'user_id',
        'status',
        'joined_at',
    ];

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sentInvitations(): HasMany
    {
        return $this->hasMany(
            OrganizationInvitation::class,
            'invited_by_membership_id'
        );
    }

    public function acceptedInvitations(): HasMany
    {
        return $this->hasMany(
            OrganizationInvitation::class,
            'accepted_by_membership_id'
        );
    }

    public function teamMemberships(): HasMany
    {
        return $this->hasMany(
            TeamMembership::class,
            'organization_membership_id'
        )->where('organization_id', $this->organization_id);
    }

    public function teams(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            Team::class,
            'team_memberships',
            'organization_membership_id',
            'team_id'
        )
            ->using(TeamMembership::class)
            ->withPivot(['organization_id', 'joined_at'])
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->withPivotValue('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function createdTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id);
    }

    public function managedTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'manager_membership_id')
            ->where('organization_id', $this->organization_id);
    }

    public function ownedCompanies(): HasMany
    {
        return $this->hasMany(Company::class, 'owner_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function createdCompanies(): HasMany
    {
        return $this->hasMany(Company::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function ownedContacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'owner_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function createdContacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function ownedLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'owner_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function createdLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function ownedDeals(): HasMany
    {
        return $this->hasMany(Deal::class, 'owner_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function createdDeals(): HasMany
    {
        return $this->hasMany(Deal::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function createdTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function ownedActivities(): HasMany
    {
        return $this->hasMany(Activity::class, 'owner_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function createdActivities(): HasMany
    {
        return $this->hasMany(Activity::class, 'created_by_membership_id')
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function roles(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            Role::class,
            'membership_roles',
            'organization_membership_id',
            'role_id'
        )
            ->using(MembershipRole::class)
            ->withPivot('organization_id')
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->wherePivot('organization_id', $this->organization_id);
        }

        return $relationship;
    }
}
