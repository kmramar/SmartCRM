<?php

namespace App\Models;

use App\Support\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'slug',
        'description',
        'is_system',
        'record_scope',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function permissions(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            Permission::class,
            'role_permissions',
            'role_id',
            'permission_id'
        )
            ->using(RolePermission::class)
            ->withPivot(['organization_id', 'permission_scope'])
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->wherePivot('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    public function memberships(): BelongsToMany
    {
        $relationship = $this->belongsToMany(
            OrganizationMembership::class,
            'membership_roles',
            'role_id',
            'organization_membership_id'
        )
            ->using(MembershipRole::class)
            ->withPivot('organization_id')
            ->withTimestamps();

        if ($this->organization_id !== null) {
            $relationship->wherePivot('organization_id', $this->organization_id);
        }

        return $relationship;
    }

    /**
     * @return list<string>
     */
    public function permissionCodes(): array
    {
        return $this->permissions
            ->where('scope', PermissionRegistry::SCOPE_ORGANIZATION)
            ->pluck('code')
            ->values()
            ->all();
    }
}
