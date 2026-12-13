<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Foreign keys that must follow a deleted job posting, keyed by table.
     *
     * @var array<string, array<string, string>>
     */
    private array $foreignKeys = [
        'applications' => ['job_id' => 'job_postings'],
        'application_documents' => ['application_id' => 'applications'],
        'ai_screenings' => ['application_id' => 'applications', 'job_id' => 'job_postings'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->replaceForeignKeys(cascade: true);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->replaceForeignKeys(cascade: false);
    }

    private function replaceForeignKeys(bool $cascade): void
    {
        foreach ($this->foreignKeys as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns, $cascade): void {
                foreach ($columns as $column => $referencedTable) {
                    $table->dropForeign([$column]);

                    $foreignKey = $table->foreign($column)->references('id')->on($referencedTable);

                    if ($cascade) {
                        $foreignKey->cascadeOnDelete();
                    } else {
                        $foreignKey->restrictOnDelete();
                    }
                }
            });
        }
    }
};
