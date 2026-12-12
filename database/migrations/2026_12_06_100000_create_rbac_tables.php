<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('code', 120);
            $table->string('scope', 24);
            $table->string('description', 255)->nullable();
            $table->timestamps(6);

            $table->unique('code', 'permissions_code_unique');
            $table->unique(['scope', 'id'], 'permissions_scope_id_unique');
        });

        DB::statement(
            "ALTER TABLE `permissions` ADD CONSTRAINT `permissions_scope_check` "
            ."CHECK (`scope` IN ('organization', 'platform'))"
        );

        Schema::create('roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();

            $table->foreignId('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->string('name', 100);
            $table->string('slug', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->string('record_scope', 24)->default('own');
            $table->timestamps(6);

            $table->unique(['organization_id', 'id'], 'roles_org_id_unique');
            $table->unique(['organization_id', 'slug'], 'roles_org_slug_unique');
            $table->index('organization_id', 'roles_org_idx');
        });

        DB::statement(
            "ALTER TABLE `roles` ADD CONSTRAINT `roles_record_scope_check` "
            ."CHECK (`record_scope` IN ('own', 'team', 'organization'))"
        );

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('permission_scope', 24)->default('organization');
            $table->timestamps(6);

            $table->primary(['organization_id', 'role_id', 'permission_id'], 'role_permissions_pkey');
            $table->index(['permission_scope', 'permission_id'], 'role_permissions_perm_idx');
            $table->index('organization_id', 'role_permissions_org_idx');

            $table->foreign(['organization_id', 'role_id'], 'role_permissions_role_fk')
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();

            $table->foreign(['permission_scope', 'permission_id'], 'role_permissions_permission_fk')
                ->references(['scope', 'id'])
                ->on('permissions')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `role_permissions` ADD CONSTRAINT `role_permissions_scope_check` "
            ."CHECK (`permission_scope` = 'organization')"
        );

        Schema::create('membership_roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('organization_membership_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps(6);

            $table->primary(
                ['organization_id', 'organization_membership_id', 'role_id'],
                'membership_roles_pkey'
            );
            $table->index(['organization_id', 'role_id'], 'membership_roles_role_idx');

            $table->foreign(
                ['organization_id', 'organization_membership_id'],
                'membership_roles_membership_fk'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(['organization_id', 'role_id'], 'membership_roles_role_fk')
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
        });

        Schema::create('platform_roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->boolean('is_system')->default(false);
            $table->timestamps(6);

            $table->unique('slug', 'platform_roles_slug_unique');
        });

        Schema::create('platform_role_permissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('permission_scope', 24)->default('platform');
            $table->timestamps(6);

            $table->primary(['role_id', 'permission_id'], 'platform_role_permissions_pkey');
            $table->index(['permission_scope', 'permission_id'], 'platform_role_permissions_perm_idx');

            $table->foreign('role_id', 'platform_role_permissions_role_fk')
                ->references('id')
                ->on('platform_roles')
                ->restrictOnDelete();

            $table->foreign(['permission_scope', 'permission_id'], 'platform_role_permissions_permission_fk')
                ->references(['scope', 'id'])
                ->on('permissions')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `platform_role_permissions` ADD CONSTRAINT `platform_role_permissions_scope_check` "
            ."CHECK (`permission_scope` = 'platform')"
        );

        Schema::create('platform_user_roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('granted_by_user_id')->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->primary(['user_id', 'role_id'], 'platform_user_roles_pkey');
            $table->index('granted_by_user_id', 'platform_user_roles_granted_by_idx');
            $table->index('role_id', 'platform_user_roles_role_idx');

            $table->foreign('user_id', 'platform_user_roles_user_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('role_id', 'platform_user_roles_role_fk')
                ->references('id')
                ->on('platform_roles')
                ->restrictOnDelete();

            $table->foreign('granted_by_user_id', 'platform_user_roles_granted_by_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::create('platform_audit_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();

            $table->foreignId('actor_user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('actor_role_slug', 100);
            $table->unsignedBigInteger('target_organization_id')->nullable();
            $table->string('target_organization_slug', 100)->nullable();
            $table->string('event_key', 120);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->index(['created_at', 'id'], 'platform_audit_created_idx');
            $table->index('actor_user_id', 'platform_audit_actor_idx');
            $table->index('target_organization_id', 'platform_audit_target_org_idx');

            $table->foreign('target_organization_id', 'platform_audit_target_org_fk')
                ->references('id')
                ->on('organizations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('platform_user_roles');
        Schema::dropIfExists('platform_role_permissions');
        Schema::dropIfExists('platform_roles');
        Schema::dropIfExists('membership_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
