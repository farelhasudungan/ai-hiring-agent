<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'plan', 'prefers_default_ai'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prefers_default_ai' => 'boolean',
        ];
    }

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
        return $this->hasMany(AiProviderSetting::class)->orderBy('id');
    }

    /**
     * Every setting a user can pick: the company's own and the default from
     * config/ai.php, the one used first in front. The default is never stored
     * and exists only when config/ai.php has a key for it.
     *
     * @return Collection<int, AiProviderSetting>
     */
    public function availableAiProviderSettings(): Collection
    {
        $settings = $this->aiProviderSettings()->get();

        if (blank(config('ai.default.api_key'))) {
            return $settings;
        }

        $default = $this->aiProviderSettings()->make(config('ai.default'))->forceFill(['id' => AiProviderSetting::DEFAULT_ID]);

        return $this->prefers_default_ai ? $settings->prepend($default) : $settings->push($default);
    }

    /**
     * The settings AI features try on their own, in order. The default only
     * takes part when it comes first, so candidate data of a company that uses
     * its own provider is not sent to the default one without being asked.
     *
     * @return Collection<int, AiProviderSetting>
     */
    public function activeAiProviderSettings(): Collection
    {
        $settings = $this->availableAiProviderSettings();

        return $settings->first()?->isDefault()
            ? $settings
            : $settings->reject(fn (AiProviderSetting $setting): bool => $setting->isDefault())->values();
    }
}
