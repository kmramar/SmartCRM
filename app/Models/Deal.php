<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'team_id',
        'name',
        'pipeline_id',
        'stage_id',
        'company_id',
        'primary_contact_id',
        'lead_id',
        'owner_membership_id',
        'created_by_membership_id',
        'priority',
        'amount',
        'currency',
        'expected_close_date',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'expected_close_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function team(): BelongsTo
    {
        $relationship = $this->belongsTo(Team::class)->withTrashed();

        if ($this->organization_id !== null) {
            $relationship->where('teams.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function pipeline(): BelongsTo
    {
        $relationship = $this->belongsTo(Pipeline::class)->withTrashed();

        if ($this->organization_id !== null) {
            $relationship->where('pipelines.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function stage(): BelongsTo
    {
        $relationship = $this->belongsTo(PipelineStage::class, 'stage_id');

        if ($this->organization_id !== null) {
            $relationship->where('pipeline_stages.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function company(): BelongsTo
    {
        $relationship = $this->belongsTo(Company::class)->withTrashed();

        if ($this->organization_id !== null) {
            $relationship->where('companies.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function contact(): BelongsTo
    {
        $relationship = $this->belongsTo(Contact::class, 'primary_contact_id')->withTrashed();

        if ($this->organization_id !== null) {
            $relationship->where('contacts.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function lead(): BelongsTo
    {
        $relationship = $this->belongsTo(Lead::class)->withTrashed();

        if ($this->organization_id !== null) {
            $relationship->where('leads.organization_id', $this->organization_id);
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

    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Task::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }

    public function activities(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Activity::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }
}
