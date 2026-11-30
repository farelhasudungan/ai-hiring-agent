<?php

namespace App\Models;

use App\Support\CompanySubdomain;
use Database\Factories\JobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id', 'title', 'department', 'location', 'status', 'description',
    'requirements', 'required_skills', 'nice_to_have', 'min_experience_years',
])]
class Job extends Model
{
    /** @use HasFactory<JobFactory> */
    use HasFactory;

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function aiScreenings(): HasMany
    {
        return $this->hasMany(AiScreening::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(JobQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(JobCriterion::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Normalized criteria rubric with effective percentage weights summing to 100.
     *
     * @return list<array{id: string, name: string, description: string, weight: int, normalized_weight: float}>
     */
    public function effectiveCriteria(): array
    {
        $configured = $this->relationLoaded('criteria')
            ? $this->criteria
            : $this->criteria()->get();

        $raw = $configured->isNotEmpty()
            ? $configured->map(fn (JobCriterion $criterion): array => [
                'id' => 'criterion_'.$criterion->id,
                'name' => $criterion->name,
                'description' => (string) ($criterion->description ?? ''),
                'weight' => max(1, (int) $criterion->weight),
            ])->values()->all()
            : JobCriterion::defaultRubric();

        $totalWeight = max(1, array_sum(array_column($raw, 'weight')));

        return array_map(static fn (array $item): array => [
            ...$item,
            'normalized_weight' => round(($item['weight'] / $totalWeight) * 100, 1),
        ], $raw);
    }

    public function portalUrl(): string
    {
        return CompanySubdomain::jobUrl($this);
    }

    public function applyUrl(): string
    {
        return CompanySubdomain::applyUrl($this);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'required_skills' => 'array',
            'nice_to_have' => 'array',
            'min_experience_years' => 'integer',
        ];
    }
}
