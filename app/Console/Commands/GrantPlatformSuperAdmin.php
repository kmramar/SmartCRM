<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\PlatformAuditLog;
use App\Models\PlatformRole;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Controlled bootstrap/revocation of the Platform Super Admin role.
 *
 * This is the ONLY supported way to grant platform privileges; there
 * is deliberately no UI or registration path. The target user must
 * already exist. Every grant/revoke is written to platform_audit_logs.
 *
 * Usage:
 *   php artisan platform:grant-super-admin user@example.com
 *   php artisan platform:grant-super-admin user@example.com --revoke
 */
class GrantPlatformSuperAdmin extends Command
{
    protected $signature = 'platform:grant-super-admin {email : Email of an existing user} {--revoke : Revoke the Super Admin role instead of granting it}';

    protected $description = 'Grant or revoke the Platform Super Admin role for an existing user (audited, CLI only)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            $this->error('No user exists with that email. Register the account first; this command never creates users or credentials.');

            return self::FAILURE;
        }

        $role = PlatformRole::query()->firstOrCreate(
            ['slug' => PlatformRole::SUPER_ADMIN_SLUG],
            ['name' => 'Super Admin', 'is_system' => true]
        );

        // Ensure platform permissions exist and are attached.
        $sync = [];
        foreach (PermissionRegistry::platformPermissions() as $code => $description) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                ['scope' => PermissionRegistry::SCOPE_PLATFORM, 'description' => $description]
            );
            $sync[$permission->getKey()] = ['permission_scope' => PermissionRegistry::SCOPE_PLATFORM];
        }
        $role->permissions()->sync($sync);

        $revoke = (bool) $this->option('revoke');

        DB::transaction(function () use ($user, $role, $revoke): void {
            $event = $revoke ? 'platform.super_admin.revoked' : 'platform.super_admin.granted';

            if ($revoke) {
                DB::table('platform_user_roles')
                    ->where('user_id', $user->getKey())
                    ->where('role_id', $role->getKey())
                    ->delete();
            } else {
                DB::table('platform_user_roles')->insertOrIgnore([
                    'user_id' => $user->getKey(),
                    'role_id' => $role->getKey(),
                    'granted_by_user_id' => null,
                    'created_at' => now(),
                ]);
            }

            PlatformAuditLog::query()->create([
                'actor_user_id' => $user->getKey(),
                'actor_role_slug' => PlatformRole::SUPER_ADMIN_SLUG,
                'event_key' => $event,
                'subject_type' => 'user',
                'subject_id' => $user->getKey(),
                'metadata' => ['via' => 'cli', 'email' => $user->email],
                'created_at' => now(),
            ]);
        });

        $this->info($revoke
            ? "Platform Super Admin revoked for {$user->email}."
            : "Platform Super Admin granted to {$user->email}.");

        return self::SUCCESS;
    }
}
