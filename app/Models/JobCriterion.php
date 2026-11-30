<?php

namespace App\Models;

use Database\Factories\JobCriterionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'job_id',
    'name',
    'description',
    'weight',
    'sort_order',
])]
class JobCriterion extends Model
{
    /** @use HasFactory<JobCriterionFactory> */
    use HasFactory;

    /**
     * Default balanced rubric used when HR has not configured custom criteria for a job.
     *
     * @return list<array{id: string, name: string, description: string, weight: int}>
     */
    public static function defaultRubric(): array
    {
        return [
            [
                'id' => 'default_skills',
                'name' => 'Keahlian Wajib & Teknis',
                'description' => 'Kecocokan keterampilan kandidat pada CV dan profil dengan keterampilan wajib serta nilai tambah lowongan.',
                'weight' => 40,
            ],
            [
                'id' => 'default_experience',
                'name' => 'Pengalaman Kerja Relevan',
                'description' => 'Durasi, kedalaman peran, dan relevansi pengalaman kerja atau proyek terhadap tanggung jawab posisi.',
                'weight' => 35,
            ],
            [
                'id' => 'default_education',
                'name' => 'Pendidikan & Kualifikasi',
                'description' => 'Kesesuaian latar belakang pendidikan, transkrip, sertifikasi, dan persyaratan formal lowongan.',
                'weight' => 15,
            ],
            [
                'id' => 'default_answers',
                'name' => 'Kesesuaian Jawaban & Profil',
                'description' => 'Kejelasan jawaban pertanyaan lamaran, motivasi, dan kelengkapan informasi pendukung.',
                'weight' => 10,
            ],
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'job_id' => 'integer',
            'weight' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
