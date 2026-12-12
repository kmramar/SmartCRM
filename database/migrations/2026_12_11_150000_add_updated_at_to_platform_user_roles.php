<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_user_roles', function (Blueprint $table): void {
            $table->dateTime('updated_at', 6)->nullable()
                ->after('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('platform_user_roles', function (Blueprint $table): void {
            $table->dropColumn('updated_at');
        });
    }
};
