<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULT_STAGES = [
        ['name' => 'New', 'sort_order' => 1, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Qualified', 'sort_order' => 2, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Proposal', 'sort_order' => 3, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Negotiation', 'sort_order' => 4, 'is_won' => false, 'is_lost' => false],
        ['name' => 'Won', 'sort_order' => 5, 'is_won' => true, 'is_lost' => false],
        ['name' => 'Lost', 'sort_order' => 6, 'is_won' => false, 'is_lost' => true],
    ];

    public function up(): void
    {
        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('pipeline_id');
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order');
            $table->unsignedTinyInteger('probability')->nullable();
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->unsignedBigInteger('won_pipeline_id')
                ->nullable()
                ->storedAs('CASE WHEN is_won = 1 THEN pipeline_id ELSE NULL END');
            $table->unsignedBigInteger('lost_pipeline_id')
                ->nullable()
                ->storedAs('CASE WHEN is_lost = 1 THEN pipeline_id ELSE NULL END');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(
                ['organization_id', 'pipeline_id', 'id'],
                'pipeline_stages_organization_pipeline_id_unique'
            );
            $table->unique(
                ['organization_id', 'pipeline_id', 'name'],
                'pipeline_stages_pipeline_name_unique'
            );
            $table->unique(
                ['organization_id', 'pipeline_id', 'sort_order'],
                'pipeline_stages_pipeline_order_unique'
            );
            $table->unique(
                ['organization_id', 'won_pipeline_id'],
                'pipeline_stages_one_won_per_pipeline_unique'
            );
            $table->unique(
                ['organization_id', 'lost_pipeline_id'],
                'pipeline_stages_one_lost_per_pipeline_unique'
            );

            $table->foreign(
                ['organization_id', 'pipeline_id'],
                'pipeline_stages_pipeline_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('pipelines')
                ->restrictOnDelete();
        });

        DB::statement(
            'ALTER TABLE `pipeline_stages`
             ADD CONSTRAINT `pipeline_stages_probability_check`
             CHECK (`probability` IS NULL OR `probability` BETWEEN 0 AND 100),
             ADD CONSTRAINT `pipeline_stages_won_check`
             CHECK (`is_won` IN (0, 1)),
             ADD CONSTRAINT `pipeline_stages_lost_check`
             CHECK (`is_lost` IN (0, 1)),
             ADD CONSTRAINT `pipeline_stages_terminal_check`
             CHECK (NOT (`is_won` = 1 AND `is_lost` = 1))'
        );

        $now = now();
        $pipelines = DB::table('pipelines')
            ->where('is_default', true)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->get(['id', 'organization_id']);

        foreach ($pipelines as $pipeline) {
            $stages = array_map(
                fn (array $stage): array => [
                    ...$stage,
                    'organization_id' => $pipeline->organization_id,
                    'pipeline_id' => $pipeline->id,
                    'probability' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                self::DEFAULT_STAGES
            );

            DB::table('pipeline_stages')->insert($stages);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_stages');
    }
};
