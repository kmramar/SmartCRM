<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $organizations = DB::table('organizations')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id']);
        $creatorMemberships = [];

        foreach ($organizations as $organization) {
            $membershipId = DB::table('organization_memberships')
                ->where('organization_id', $organization->id)
                ->orderBy('id')
                ->value('id');

            if ($membershipId === null) {
                throw new RuntimeException(
                    "Cannot provision a default pipeline for organization {$organization->id}: no membership exists."
                );
            }

            $creatorMemberships[$organization->id] = $membershipId;
        }

        Schema::create('pipelines', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by_membership_id');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->unsignedBigInteger('default_organization_id')
                ->nullable()
                ->storedAs(
                    'CASE WHEN is_default = 1 AND is_active = 1 AND deleted_at IS NULL THEN organization_id ELSE NULL END'
                );

            $table->unique(
                ['organization_id', 'id'],
                'pipelines_organization_id_unique'
            );
            $table->unique(
                ['organization_id', 'name'],
                'pipelines_organization_name_unique'
            );
            $table->unique(
                ['default_organization_id'],
                'pipelines_default_organization_unique'
            );
            $table->index(
                ['organization_id', 'created_by_membership_id'],
                'pipelines_creator_membership_index'
            );

            $table->foreign('organization_id', 'pipelines_organization_foreign')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'created_by_membership_id'],
                'pipelines_creator_membership_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();
        });

        DB::statement(
            'ALTER TABLE `pipelines`
             ADD CONSTRAINT `pipelines_default_check`
             CHECK (`is_default` IN (0, 1)),
             ADD CONSTRAINT `pipelines_active_check`
             CHECK (`is_active` IN (0, 1))'
        );

        $now = now();

        foreach ($creatorMemberships as $organizationId => $membershipId) {
            DB::table('pipelines')->insert([
                'organization_id' => $organizationId,
                'name' => 'Sales Pipeline',
                'is_default' => true,
                'is_active' => true,
                'created_by_membership_id' => $membershipId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pipelines');
    }
};
