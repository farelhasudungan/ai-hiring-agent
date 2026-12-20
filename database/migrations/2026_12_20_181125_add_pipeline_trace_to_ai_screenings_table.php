<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_screenings', function (Blueprint $table): void {
            $table->json('pipeline_trace')->nullable()->after('parsed_response');
        });
    }

    public function down(): void
    {
        Schema::table('ai_screenings', function (Blueprint $table): void {
            $table->dropColumn('pipeline_trace');
        });
    }
};
