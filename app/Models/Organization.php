<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'status',
    ];

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(OrganizationSettings::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function contactCompanies(): HasMany
    {
        return $this->hasMany(ContactCompany::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class)
            ->withAttributes(['organization_id' => $this->getKey()]);
    }

    public function pipelines(): HasMany
    {
        return $this->hasMany(Pipeline::class)
            ->withAttributes(['organization_id' => $this->getKey()]);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class)
            ->withAttributes(['organization_id' => $this->getKey()]);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)
            ->withAttributes(['organization_id' => $this->getKey()]);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)
            ->withAttributes(['organization_id' => $this->getKey()]);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class)
            ->where('roles.organization_id', $this->getKey());
    }
}
