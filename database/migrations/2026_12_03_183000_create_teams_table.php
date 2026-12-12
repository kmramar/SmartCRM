<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('name', 160);
            $table->string('slug', 100);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('active');
            $table->unsignedBigInteger('manager_membership_id')->nullable();
            $table->unsignedBigInteger('created_by_membership_id');

            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(
                ['organization_id', 'id'],
                'teams_organization_id_unique'
            );
            $table->unique(
                ['organization_id', 'slug'],
                'teams_organization_slug_unique'
            );
            $table->index(
                ['organization_id', 'manager_membership_id'],
                'teams_manager_membership_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'teams_creator_membership_index'
            );
            $table->index(
                ['organization_id', 'status', 'deleted_at', 'name'],
                'teams_listing_index'
            );

            $table->foreign('organization_id', 'teams_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'manager_membership_id'],
                'teams_manager_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'teams_creator_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `teams`
             ADD CONSTRAINT `teams_status_check`
             CHECK (`status` IN ('active', 'inactive'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
