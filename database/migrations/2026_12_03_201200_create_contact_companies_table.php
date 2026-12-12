<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_companies', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('company_id');
            $table->string('relationship_title', 120)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('primary_contact_key')
                ->nullable()
                ->storedAs('CASE WHEN is_primary = 1 THEN contact_id ELSE NULL END');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->primary(
                ['organization_id', 'contact_id', 'company_id'],
                'contact_companies_primary'
            );
            $table->unique(
                ['organization_id', 'primary_contact_key'],
                'contact_companies_primary_per_contact_unique'
            );
            $table->index(
                ['organization_id', 'company_id', 'contact_id'],
                'contact_companies_company_contact_index'
            );

            $table->foreign(
                ['organization_id', 'contact_id'],
                'contact_companies_contact_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('contacts')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'company_id'],
                'contact_companies_company_foreign'
            )
                ->references(['organization_id', 'id'])
                ->on('companies')
                ->restrictOnDelete();
        });

        DB::statement(
            'ALTER TABLE `contact_companies`
             ADD CONSTRAINT `contact_companies_primary_check`
             CHECK (`is_primary` IN (0, 1))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_companies');
    }
};
