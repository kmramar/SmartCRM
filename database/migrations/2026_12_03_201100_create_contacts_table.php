<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('full_name', 200);
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->unsignedBigInteger('owner_membership_id');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->string('status', 24);

            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(
                ['organization_id', 'id'],
                'contacts_organization_id_unique'
            );
            $table->index(
                ['organization_id', 'team_id', 'updated_at', 'id'],
                'contacts_team_updated_index'
            );
            $table->index(
                ['organization_id', 'owner_membership_id', 'updated_at', 'id'],
                'contacts_owner_updated_index'
            );
            $table->index(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'contacts_team_owner_membership_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'contacts_creator_membership_index'
            );

            $table->foreign('organization_id', 'contacts_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id'],
                'contacts_team_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'owner_membership_id'],
                'contacts_owner_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'contacts_creator_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'contacts_team_owner_membership_foreign'
            )
                ->references(['organization_id', 'team_id', 'organization_membership_id'])
                ->on('team_memberships')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `contacts`
             ADD CONSTRAINT `contacts_status_check`
             CHECK (`status` IN ('new', 'active', 'inactive'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
