<?php

namespace App\Models;

use Database\Factories\JobPostingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'company_id',
    'title',
    'department',
    'location',
    'status',
    'description',
    'requirements',
    'required_skills',
    'nice_to_have',
    'min_experience_years',
])]
#[Hidden(['google_form_token_hash'])]
class JobPosting extends Model
{
    /** @use HasFactory<JobPostingFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public const STATUSES = ['draft', 'open', 'closed'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required_skills' => 'array',
            'nice_to_have' => 'array',
            'min_experience_years' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'job_id');
    }

    /**
     * Applications whose resume is parsed and that still wait for (or failed)
     * an AI screening. With $includeScored, scored candidates qualify for a re-run.
     *
     * @return HasMany<Application, $this>
     */
    public function screenableApplications(bool $includeScored = false): HasMany
    {
        return $this->applications()
            ->whereIn('status', $includeScored ? Application::SELECTABLE_STATUSES : Application::SCREENABLE_STATUSES)
            ->whereHas('documents', fn ($query) => $query->where('parsing_status', 'success')->whereNotNull('parsed_text'));
    }

    /**
     * @return HasMany<AiScreening, $this>
     */
    public function aiScreenings(): HasMany
    {
        return $this->hasMany(AiScreening::class, 'job_id');
    }

    /**
     * Find the posting a Google Form sends its responses to with this token.
     */
    public static function findByGoogleFormToken(?string $token): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        return self::query()->where('google_form_token_hash', hash('sha256', $token))->first();
    }

    /**
     * Give the posting a new Google Form token, which replaces any earlier one.
     *
     * Only a hash is stored, so the returned token can be shown once and never again.
     */
    public function connectGoogleForm(): string
    {
        $token = Str::random(48);
        $this->forceFill(['google_form_token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public function disconnectGoogleForm(): void
    {
        $this->forceFill(['google_form_token_hash' => null])->save();
    }

    public function hasGoogleForm(): bool
    {
        return $this->google_form_token_hash !== null;
    }
}
