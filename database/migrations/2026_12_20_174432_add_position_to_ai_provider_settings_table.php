<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table): void {
            $table->unsignedInteger('position')->default(0)->after('api_key');
        });

        DB::table('ai_provider_settings')
            ->orderBy('company_id')
            ->orderBy('id')
            ->get(['id', 'company_id'])
            ->groupBy('company_id')
            ->each(function ($rows): void {
                foreach ($rows->values() as $index => $row) {
                    DB::table('ai_provider_settings')
                        ->where('id', $row->id)
                        ->update(['position' => $index + 1]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table): void {
            $table->dropColumn('position');
        });
    }
};
