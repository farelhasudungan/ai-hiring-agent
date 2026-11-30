<?php

namespace App\Models;

use Database\Factories\ApplicationDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'application_id', 'type', 'file_name', 'file_path', 'mime_type',
    'size_bytes', 'parsing_status', 'parsed_text', 'error_message',
])]
class ApplicationDocument extends Model
{
    /** @use HasFactory<ApplicationDocumentFactory> */
    use HasFactory;

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return [
            'resume' => 'CV / Resume',
            'transcript' => 'Transkrip Nilai',
            'diploma' => 'Ijazah',
            'certificate' => 'Sertifikat',
            'portfolio' => 'Portofolio',
            'cover_letter' => 'Cover Letter',
            'other' => 'Dokumen Lainnya',
        ];
    }

    /** @return array<string, string> */
    public static function supportingTypeOptions(): array
    {
        return [
            'transcript' => 'Transkrip Nilai',
            'diploma' => 'Ijazah',
            'certificate' => 'Sertifikat',
            'portfolio' => 'Portofolio',
            'other' => 'Dokumen Lainnya',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function aiScreenings(): HasMany
    {
        return $this->hasMany(AiScreening::class, 'document_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'application_id' => 'integer',
            'size_bytes' => 'integer',
        ];
    }
}
