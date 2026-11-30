<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('tagline')->nullable()->after('plan');
            $table->text('about')->nullable()->after('tagline');
            $table->string('website_url')->nullable()->after('about');
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->json('candidate_profile')->nullable()->after('notes');
        });

        Schema::create('job_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->index()->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('label');
            $table->string('type', 32)->default('text')
                ->comment('text, textarea, number, email, url, date, select, radio, checkbox, yes_no, file');
            $table->string('placeholder')->nullable();
            $table->string('help_text', 500)->nullable();
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['job_id', 'key']);
            $table->index(['job_id', 'sort_order']);
        });

        Schema::create('application_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('job_question_id')->nullable()->index()->constrained('job_questions')->nullOnDelete();
            $table->string('question_label');
            $table->string('question_type', 32);
            $table->text('answer_text')->nullable();
            $table->json('answer_json')->nullable();
            $table->foreignId('document_id')->nullable()->index()->constrained('application_documents')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_answers');
        Schema::dropIfExists('job_questions');

        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn('candidate_profile');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['tagline', 'about', 'website_url']);
        });
    }
};
