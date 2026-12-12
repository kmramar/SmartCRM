<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PlatformRole extends Model
{
    public const SUPER_ADMIN_SLUG = 'super-admin';

    protected $fillable = [
        'name',
        'slug',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            'platform_role_permissions',
            'role_id',
            'permission_id'
        )
            ->withPivot('permission_scope')
            ->withTimestamps();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'platform_user_roles', 'role_id', 'user_id')
            ->using(PlatformUserRole::class)
            ->withPivot('created_at', 'granted_by_user_id');
    }

    /**
     * @return list<string>
     */
    public function permissionCodes(): array
    {
        return $this->permissions->pluck('code')->values()->all();
    }
}
