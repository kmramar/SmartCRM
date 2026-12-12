<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('name', 200);
            $table->string('website', 255)->nullable();
            $table->string('industry', 100)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 254)->nullable();
            $table->json('address')->nullable();
            $table->unsignedBigInteger('owner_membership_id');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->string('status', 24)->default('active');

            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(
                ['organization_id', 'id'],
                'companies_organization_id_unique'
            );
            $table->index(
                ['organization_id', 'team_id', 'updated_at', 'id'],
                'companies_team_updated_index'
            );
            $table->index(
                ['organization_id', 'owner_membership_id', 'updated_at', 'id'],
                'companies_owner_updated_index'
            );
            $table->index(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'companies_team_owner_membership_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'companies_creator_membership_index'
            );

            $table->foreign('organization_id', 'companies_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id'],
                'companies_team_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'owner_membership_id'],
                'companies_owner_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'companies_creator_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'companies_team_owner_membership_foreign'
            )
                ->references(['organization_id', 'team_id', 'organization_membership_id'])
                ->on('team_memberships')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `companies`
             ADD CONSTRAINT `companies_status_check`
             CHECK (`status` IN ('active', 'prospect', 'inactive'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
