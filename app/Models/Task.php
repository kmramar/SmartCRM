<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'team_id',
        'task_type',
        'title',
        'description',
        'status',
        'priority',
        'due_at',
        'remind_at',
        'completed_at',
        'assigned_membership_id',
        'created_by_membership_id',
        'contact_id',
        'company_id',
        'deal_id',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'remind_at' => 'datetime',
            'completed_at' => 'datetime',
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

    public function assigneeMembership(): BelongsTo
    {
        $relationship = $this->belongsTo(OrganizationMembership::class, 'assigned_membership_id');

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
