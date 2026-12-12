<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationInvitation extends Model
{
    protected $fillable = [
        'organization_id',
        'email',
        'token_hash',
        'invited_by_membership_id',
        'accepted_by_membership_id',
        'status',
        'expires_at',
        'accepted_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(
            OrganizationMembership::class,
            'invited_by_membership_id'
        );
    }

    public function accepter(): BelongsTo
    {
        return $this->belongsTo(
            OrganizationMembership::class,
            'accepted_by_membership_id'
        );
    }
}
