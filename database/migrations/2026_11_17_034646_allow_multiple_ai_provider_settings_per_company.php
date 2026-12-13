<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table) {
            $table->index('company_id');
            $table->dropUnique(['company_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table) {
            $table->unique('company_id');
            $table->dropIndex(['company_id']);
        });
    }
};
