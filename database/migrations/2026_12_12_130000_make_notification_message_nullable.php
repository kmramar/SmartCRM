<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laravel's database notification channel does not populate the
     * legacy `message` column, so it must allow null values.
     */
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->text('message')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->text('message')->nullable(false)->change();
        });
    }
};
