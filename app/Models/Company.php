<?php

namespace App\Models;

use App\Services\Ai\AiProviderManager;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'plan'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<JobPosting, $this>
     */
    public function jobPostings(): HasMany
    {
        return $this->hasMany(JobPosting::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * The company's AI providers in the order they are tried as fallbacks.
     *
     * @return HasMany<AiProviderSetting, $this>
     */
    public function aiProviderSettings(): HasMany
    {
        return $this->hasMany(AiProviderSetting::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Whether the company can make AI requests (own provider or app default).
     */
    public function hasAiProvider(): bool
    {
        return $this->aiProviderSettings()->exists()
            || app(AiProviderManager::class)->defaultSetting() !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_ai_position' => 'integer',
        ];
    }
}
