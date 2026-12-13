<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->string('source_url', 2048)->nullable()->after('file_path')->comment('remote file the document is downloaded from, e.g. a Google Drive link');
            $table->string('file_path')->nullable()->change();
            $table->string('type')->comment('resume, cover_letter, portfolio, sheet_row, other')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Documents that were never downloaded have no file and are removed,
     * because file_path becomes required again.
     */
    public function down(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropColumn('source_url');
        });

        DB::table('application_documents')->whereNull('file_path')->delete();

        Schema::table('application_documents', function (Blueprint $table) {
            $table->string('file_path')->nullable(false)->change();
            $table->string('type')->comment('resume, cover_letter, portfolio')->change();
        });
    }
};
