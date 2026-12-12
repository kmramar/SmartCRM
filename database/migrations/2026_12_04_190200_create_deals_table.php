<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('name', 200);
            $table->unsignedBigInteger('pipeline_id');
            $table->unsignedBigInteger('stage_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('primary_contact_id');
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('owner_membership_id');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->string('priority', 16)->default('medium');
            $table->decimal('amount', 19, 4);
            $table->char('currency', 3);
            $table->date('expected_close_date');
            $table->dateTime('closed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(
                ['organization_id', 'id'],
                'deals_organization_id_unique'
            );
            $table->index(
                ['organization_id', 'pipeline_id', 'stage_id', 'updated_at', 'id'],
                'deals_pipeline_stage_updated_index'
            );
            $table->index(
                ['organization_id', 'team_id', 'updated_at', 'id'],
                'deals_team_updated_index'
            );
            $table->index(
                ['organization_id', 'owner_membership_id', 'updated_at', 'id'],
                'deals_owner_updated_index'
            );
            $table->index(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'deals_team_owner_membership_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'deals_creator_membership_index'
            );
            $table->index(
                ['organization_id', 'primary_contact_id', 'company_id'],
                'deals_contact_company_index'
            );
            $table->index(
                ['organization_id', 'lead_id'],
                'deals_lead_index'
            );
            $table->index(
                ['organization_id', 'expected_close_date', 'id'],
                'deals_expected_close_index'
            );

            $table->foreign('organization_id', 'deals_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id'],
                'deals_team_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'pipeline_id'],
                'deals_pipeline_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('pipelines')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'pipeline_id', 'stage_id'],
                'deals_pipeline_stage_foreign'
            )
                ->references(['organization_id', 'pipeline_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'primary_contact_id', 'company_id'],
                'deals_contact_company_foreign'
            )
                ->references(['organization_id', 'contact_id', 'company_id'])
                ->on('contact_companies')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'lead_id'],
                'deals_lead_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('leads')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'owner_membership_id'],
                'deals_owner_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'deals_creator_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'deals_team_owner_membership_foreign'
            )
                ->references(['organization_id', 'team_id', 'organization_membership_id'])
                ->on('team_memberships')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `deals`
             ADD CONSTRAINT `deals_priority_check`
             CHECK (`priority` IN ('low', 'medium', 'high')),
             ADD CONSTRAINT `deals_amount_check`
             CHECK (`amount` >= 0)"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('deals');
    }
};
