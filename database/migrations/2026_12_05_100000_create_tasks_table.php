<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('task_type', 24)->default('task');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('pending');
            $table->string('priority', 16)->default('medium');
            $table->dateTime('due_at', 6);
            $table->dateTime('remind_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->unsignedBigInteger('assigned_membership_id');
            $table->unsignedBigInteger('created_by_membership_id');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('deal_id')->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();

            $table->unique(['organization_id', 'id'], 'tasks_org_id_unique');
            $table->index(
                ['organization_id', 'team_id', 'status', 'due_at', 'id'],
                'tasks_team_status_due_index'
            );
            $table->index(
                ['organization_id', 'assigned_membership_id', 'status', 'due_at', 'id'],
                'tasks_owner_status_due_index'
            );
            $table->index(
                ['organization_id', 'team_id', 'assigned_membership_id'],
                'tasks_team_owner_index'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'tasks_creator_index'
            );
            $table->index(['organization_id', 'contact_id'], 'tasks_contact_index');
            $table->index(['organization_id', 'company_id'], 'tasks_company_index');
            $table->index(['organization_id', 'deal_id'], 'tasks_deal_index');

            $table->foreign('organization_id', 'tasks_organization_foreign')
                ->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'team_id'],
                'tasks_team_foreign'
            )->references(['organization_id', 'id'])->on('teams')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'assigned_membership_id'],
                'tasks_owner_foreign'
            )->references(['organization_id', 'id'])->on('organization_memberships')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'tasks_creator_foreign'
            )->references(['organization_id', 'id'])->on('organization_memberships')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'team_id', 'assigned_membership_id'],
                'tasks_team_owner_foreign'
            )->references([
                'organization_id',
                'team_id',
                'organization_membership_id',
            ])->on('team_memberships')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'contact_id'],
                'tasks_contact_foreign'
            )->references(['organization_id', 'id'])->on('contacts')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'company_id'],
                'tasks_company_foreign'
            )->references(['organization_id', 'id'])->on('companies')->restrictOnDelete();
            $table->foreign(
                ['organization_id', 'deal_id'],
                'tasks_deal_foreign'
            )->references(['organization_id', 'id'])->on('deals')->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `tasks`
             ADD CONSTRAINT `tasks_type_check`
                 CHECK (`task_type` IN ('task', 'follow_up')),
             ADD CONSTRAINT `tasks_status_check`
                 CHECK (`status` IN ('pending', 'in_progress', 'completed', 'cancelled')),
             ADD CONSTRAINT `tasks_priority_check`
                 CHECK (`priority` IN ('low', 'medium', 'high', 'urgent')),
             ADD CONSTRAINT `tasks_completion_check`
                 CHECK ((`status` = 'completed' AND `completed_at` IS NOT NULL)
                     OR (`status` <> 'completed' AND `completed_at` IS NULL)),
             ADD CONSTRAINT `tasks_reminder_check`
                 CHECK (`remind_at` IS NULL OR `remind_at` <= `due_at`)"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
