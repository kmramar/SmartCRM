<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('full_name', 200);
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('company_name', 200)->nullable();
            $table->string('source', 80)->nullable();
            $table->string('status', 24)->default('new');
            $table->unsignedBigInteger('owner_membership_id');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->unsignedBigInteger('converted_contact_id')->nullable();
            $table->unsignedBigInteger('converted_company_id')->nullable();
            $table->dateTime('converted_at', 6)->nullable();

            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(
                ['organization_id', 'id'],
                'leads_organization_id_unique'
            );
            $table->index(
                ['organization_id', 'team_id', 'updated_at', 'id'],
                'leads_team_updated_index'
            );
            $table->index(
                ['organization_id', 'owner_membership_id', 'updated_at', 'id'],
                'leads_owner_updated_index'
            );
            $table->index(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'leads_team_owner_membership_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'leads_creator_membership_index'
            );
            $table->index(
                ['organization_id', 'converted_contact_id'],
                'leads_converted_contact_index'
            );
            $table->index(
                ['organization_id', 'converted_company_id'],
                'leads_converted_company_index'
            );
            $table->index(
                ['organization_id', 'status', 'created_at', 'id'],
                'leads_status_created_index'
            );

            $table->foreign('organization_id', 'leads_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id'],
                'leads_team_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'owner_membership_id'],
                'leads_owner_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'leads_creator_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id', 'owner_membership_id'],
                'leads_team_owner_membership_foreign'
            )
                ->references(['organization_id', 'team_id', 'organization_membership_id'])
                ->on('team_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'converted_contact_id'],
                'leads_converted_contact_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('contacts')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'converted_company_id'],
                'leads_converted_company_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('companies')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `leads`
             ADD CONSTRAINT `leads_status_check`
             CHECK (`status` IN ('new', 'contacted', 'qualified', 'unqualified', 'converted')),
             ADD CONSTRAINT `leads_conversion_check`
             CHECK (
                 (`status` = 'converted'
                     AND `converted_at` IS NOT NULL
                     AND (`converted_contact_id` IS NOT NULL OR `converted_company_id` IS NOT NULL))
                 OR
                 (`status` <> 'converted'
                     AND `converted_at` IS NULL
                     AND `converted_contact_id` IS NULL
                     AND `converted_company_id` IS NULL)
             )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
