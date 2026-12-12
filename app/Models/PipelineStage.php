<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PipelineStage extends Model
{
    protected $fillable = [
        'organization_id',
        'pipeline_id',
        'name',
        'sort_order',
        'probability',
        'is_won',
        'is_lost',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'probability' => 'integer',
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function pipeline(): BelongsTo
    {
        $relationship = $this->belongsTo(Pipeline::class)->withTrashed();

        if ($this->organization_id !== null) {
            $relationship->where('pipelines.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function deals(): HasMany
    {
        $relationship = $this->hasMany(Deal::class, 'stage_id');

        if ($this->organization_id !== null) {
            $relationship
                ->where('organization_id', $this->organization_id)
                ->withAttributes(['organization_id' => $this->organization_id]);
        }

        return $relationship;
    }
}
