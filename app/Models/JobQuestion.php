<?php

namespace App\Models;

use Database\Factories\JobQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'job_id',
    'key',
    'label',
    'type',
    'placeholder',
    'help_text',
    'options',
    'is_required',
    'sort_order',
])]
class JobQuestion extends Model
{
    /** @use HasFactory<JobQuestionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return [
            'text' => 'Teks singkat',
            'textarea' => 'Paragraf / esai',
            'number' => 'Angka',
            'email' => 'Email',
            'url' => 'Tautan (URL)',
            'date' => 'Tanggal',
            'select' => 'Pilihan dropdown',
            'radio' => 'Pilihan tunggal (radio)',
            'checkbox' => 'Pilihan ganda (checkbox)',
            'yes_no' => 'Ya / Tidak',
            'file' => 'Unggah berkas (Transkrip Nilai, Ijazah, Sertifikat, dll.)',
        ];
    }

    /** @return list<string> */
    public static function choiceTypes(): array
    {
        return ['select', 'radio', 'checkbox'];
    }

    public function requiresOptions(): bool
    {
        return in_array($this->type, self::choiceTypes(), true);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ApplicationAnswer::class);
    }

    /** @return list<string> */
    public function normalizedOptions(): array
    {
        if (! is_array($this->options)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $option): string => trim((string) $option), $this->options),
            static fn (string $option): bool => $option !== '',
        ));
    }

    protected static function booted(): void
    {
        static::creating(function (JobQuestion $question): void {
            if (filled($question->key)) {
                return;
            }

            $base = Str::substr(Str::slug($question->label, '_'), 0, 48) ?: 'question';
            $candidate = $base;
            $suffix = 2;

            while (static::query()
                ->where('job_id', $question->job_id)
                ->where('key', $candidate)
                ->exists()) {
                $suffixText = '_'.$suffix;
                $candidate = Str::substr($base, 0, 64 - strlen($suffixText)).$suffixText;
                $suffix++;
            }

            $question->key = $candidate;
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'job_id' => 'integer',
            'options' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
