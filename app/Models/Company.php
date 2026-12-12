<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'team_id',
        'name',
        'website',
        'industry',
        'phone',
        'email',
        'address',
        'owner_membership_id',
        'created_by_membership_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'address' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function team(): BelongsTo
    {
        $relationship = $this->belongsTo(Team::class);

        if ($this->organization_id !== null) {
            $relationship->where('teams.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function ownerMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(
            OrganizationMembership::class,
            'owner_membership_id'
        );

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function creatorMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(
            OrganizationMembership::class,
            'created_by_membership_id'
        );

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function contactAssociations(): HasMany
    {
        $relationship = $this->hasMany(ContactCompany::class, 'company_id');

        if ($this->organization_id !== null) {
            $relationship
                ->where('organization_id', $this->organization_id)
                ->withAttributes(['organization_id' => $this->organization_id]);
        }

        return $relationship;
    }

    public function contacts(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            Contact::class,
            'contact_companies',
            'company_id',
            'contact_id'
        )
            ->using(ContactCompany::class)
            ->withPivot([
                'organization_id',
                'relationship_title',
                'is_primary',
                'primary_contact_key',
            ])
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->withPivotValue('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }
}
