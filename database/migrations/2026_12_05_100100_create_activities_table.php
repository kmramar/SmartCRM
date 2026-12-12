<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('type', 24);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('scheduled');
            $table->dateTime('scheduled_at', 6)->nullable();
            $table->dateTime('occurred_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('outcome', 200)->nullable();
            $table->unsignedBigInteger('owner_membership_id');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('deal_id')->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(['organization_id', 'id'], 'activities_org_id_unique');
            $table->index(
                ['organization_id', 'scheduled_at', 'id'],
                'activities_scheduled_index'
            );
            $table->index(
                ['organization_id', 'occurred_at', 'id'],
                'activities_occurred_index'
            );
            $table->index(
                ['organization_id', 'owner_membership_id', 'scheduled_at', 'id'],
                'activities_owner_scheduled_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'activities_creator_index'
            );
            $table->index(['organization_id', 'team_id'], 'activities_team_index');
            $table->index(['organization_id', 'contact_id'], 'activities_contact_index');
            $table->index(['organization_id', 'company_id'], 'activities_company_index');
            $table->index(['organization_id', 'deal_id'], 'activities_deal_index');

            $table->foreign('organization_id', 'activities_organization_foreign')
                ->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'team_id'],
                'activities_team_foreign'
            )->references(['organization_id', 'id'])->on('teams')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'owner_membership_id'],
                'activities_owner_foreign'
            )->references(['organization_id', 'id'])->on('organization_memberships')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'activities_creator_foreign'
            )->references(['organization_id', 'id'])->on('organization_memberships')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'activities_team_owner_foreign'
            )->references([
                'organization_id',
                'team_id',
                'organization_membership_id',
            ])->on('team_memberships')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'contact_id'],
                'activities_contact_foreign'
            )->references(['organization_id', 'id'])->on('contacts')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'company_id'],
                'activities_company_foreign'
            )->references(['organization_id', 'id'])->on('companies')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'deal_id'],
                'activities_deal_foreign'
            )->references(['organization_id', 'id'])->on('deals')->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `activities`
             ADD CONSTRAINT `activities_type_check`
                 CHECK (`type` IN ('call', 'email', 'meeting', 'note')),
             ADD CONSTRAINT `activities_status_check`
                 CHECK (`status` IN ('scheduled', 'completed', 'cancelled')),
             ADD CONSTRAINT `activities_lifecycle_check`
                 CHECK (
                     (`status` = 'scheduled'
                         AND `scheduled_at` IS NOT NULL
                         AND `occurred_at` IS NULL
                         AND `cancelled_at` IS NULL)
                     OR (`status` = 'completed'
                         AND `occurred_at` IS NOT NULL
                         AND `cancelled_at` IS NULL)
                     OR (`status` = 'cancelled'
                         AND `scheduled_at` IS NOT NULL
                         AND `cancelled_at` IS NOT NULL
                         AND `occurred_at` IS NULL)
                 )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
