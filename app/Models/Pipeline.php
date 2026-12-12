<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pipeline extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'is_default',
        'is_active',
        'created_by_membership_id',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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

    public function stages(): HasMany
    {
        $relationship = $this->hasMany(PipelineStage::class)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($this->organization_id !== null) {
            $relationship
                ->where('organization_id', $this->organization_id)
                ->withAttributes(['organization_id' => $this->organization_id]);
        }

        return $relationship;
    }

    public function deals(): HasMany
    {
        $relationship = $this->hasMany(Deal::class);

        if ($this->organization_id !== null) {
            $relationship
                ->where('organization_id', $this->organization_id)
                ->withAttributes(['organization_id' => $this->organization_id]);
        }

        return $relationship;
    }
}
