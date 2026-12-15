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
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('google_form_token_hash', 64)->nullable()->unique()->comment('sha256 of the token a connected Google Form sends its responses with');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropUnique(['google_form_token_hash']);
            $table->dropColumn('google_form_token_hash');
        });
    }
};
