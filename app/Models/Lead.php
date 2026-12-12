<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'team_id',
        'full_name',
        'email',
        'phone',
        'company_name',
        'source',
        'status',
        'owner_membership_id',
        'created_by_membership_id',
        'converted_contact_id',
        'converted_company_id',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'converted_at' => 'datetime',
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

    public function convertedContact(): BelongsTo
    {
        $relationship = $this->belongsTo(Contact::class, 'converted_contact_id');

        if ($this->organization_id !== null) {
            $relationship->where('contacts.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function convertedCompany(): BelongsTo
    {
        $relationship = $this->belongsTo(Company::class, 'converted_company_id');

        if ($this->organization_id !== null) {
            $relationship->where('companies.organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class)
            ->where('organization_id', $this->organization_id)
            ->withAttributes(['organization_id' => $this->organization_id]);
    }
}
