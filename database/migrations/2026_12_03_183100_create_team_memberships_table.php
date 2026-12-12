<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_memberships', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('team_id');
            $table->unsignedBigInteger('organization_membership_id');
            $table->dateTime('joined_at', 6);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->primary(
                ['organization_id', 'team_id', 'organization_membership_id'],
                'team_memberships_primary'
            );
            $table->index(
                ['organization_id', 'organization_membership_id', 'team_id'],
                'team_memberships_membership_team_index'
            );

            $table->foreign('organization_id', 'team_memberships_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'team_id'],
                'team_memberships_team_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'organization_membership_id'],
                'team_memberships_organization_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_memberships');
    }
};
