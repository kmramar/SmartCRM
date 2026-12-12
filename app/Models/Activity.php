<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Activity extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'team_id',
        'type',
        'title',
        'description',
        'status',
        'scheduled_at',
        'occurred_at',
        'cancelled_at',
        'duration_minutes',
        'outcome',
        'owner_membership_id',
        'created_by_membership_id',
        'contact_id',
        'company_id',
        'deal_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'occurred_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
        $relationship = $this->belongsTo(OrganizationMembership::class, 'owner_membership_id');

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function creatorMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(OrganizationMembership::class, 'created_by_membership_id');

        if ($this->organization_id !== null) {
            $relationship->where('organization_memberships.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function contact(): BelongsTo
    {
        $relationship = $this->belongsTo(Contact::class);

        if ($this->organization_id !== null) {
            $relationship->where('contacts.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function company(): BelongsTo
    {
        $relationship = $this->belongsTo(Company::class);

        if ($this->organization_id !== null) {
            $relationship->where('companies.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function deal(): BelongsTo
    {
        $relationship = $this->belongsTo(Deal::class);

        if ($this->organization_id !== null) {
            $relationship->where('deals.organization_id', $this->organization_id);
        }

        return $relationship;
    }
}
