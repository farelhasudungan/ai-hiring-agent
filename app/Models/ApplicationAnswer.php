<?php

namespace App\Models;

use Database\Factories\ApplicationAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'application_id',
    'job_question_id',
    'question_label',
    'question_type',
    'answer_text',
    'answer_json',
    'document_id',
])]
class ApplicationAnswer extends Model
{
    /** @use HasFactory<ApplicationAnswerFactory> */
    use HasFactory;

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(JobQuestion::class, 'job_question_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ApplicationDocument::class, 'document_id');
    }

    public function displayValue(): string
    {
        if ($this->question_type === 'file') {
            return $this->document?->file_name ?? ($this->answer_text ?: '—');
        }

        if ($this->question_type === 'yes_no') {
            return match ($this->answer_text) {
                'yes' => 'Ya',
                'no' => 'Tidak',
                default => '—',
            };
        }

        if (is_array($this->answer_json) && $this->answer_json !== []) {
            return implode(', ', array_map(static fn (mixed $item): string => (string) $item, $this->answer_json));
        }

        return filled($this->answer_text) ? (string) $this->answer_text : '—';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'application_id' => 'integer',
            'job_question_id' => 'integer',
            'answer_json' => 'array',
            'document_id' => 'integer',
        ];
    }
}
