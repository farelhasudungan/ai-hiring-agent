<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'company_id',
    'job_id',
    'full_name',
    'email',
    'phone',
    'linkedin_url',
    'portfolio_url',
    'source',
    'status',
    'latest_match_score',
    'latest_ai_status',
    'latest_ai_at',
    'submitted_at',
    'reviewed_at',
    'reviewed_by',
    'notes',
])]
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory;

    /**
     * Statuses of applications still waiting for their first (or a retried) AI screening.
     *
     * @var list<string>
     */
    public const SCREENABLE_STATUSES = ['received', 'queued', 'failed'];

    /**
     * Statuses from which a user can explicitly start a screening, which also
     * allows running an already scored candidate again.
     *
     * @var list<string>
     */
    public const SELECTABLE_STATUSES = ['received', 'queued', 'failed', 'scored'];

    /**
     * Statuses a background job is still working on, so the page showing them goes stale.
     *
     * @var list<string>
     */
    public const IN_PROGRESS_STATUSES = ['parsing', 'analyzing'];

    /**
     * Statuses that are still driven by document intake. Later statuses are
     * owned by screening and review and are never changed by intake.
     *
     * @var list<string>
     */
    public const INTAKE_STATUSES = ['received', 'parsing', 'queued', 'failed'];

    /**
     * Decisions a recruiter can record, keyed by the status they set, with their labels.
     *
     * @var array<string, string>
     */
    public const DECISIONS = [
        'shortlisted' => 'Shortlisted',
        'interview' => 'Interview',
        'hired' => 'Hired',
        'rejected' => 'Rejected',
    ];

    /**
     * Statuses a recruiter can decide from: every status not owned by a
     * running intake or screening job.
     *
     * @var list<string>
     */
    public const DECIDABLE_STATUSES = ['received', 'queued', 'failed', 'scored', 'shortlisted', 'interview', 'hired', 'rejected'];

    /**
     * Order in which documents are presented to the AI, and their section titles.
     *
     * @var array<string, string>
     */
    public const DOCUMENT_SECTIONS = [
        'sheet_row' => 'APPLICATION FORM DATA',
        'form_response' => 'APPLICATION FORM DATA',
        'resume' => 'RESUME',
        'cover_letter' => 'COVER LETTER',
        'portfolio' => 'PORTFOLIO',
        'other' => 'OTHER DOCUMENT',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latest_match_score' => 'integer',
            'latest_ai_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<JobPosting, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<ApplicationDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    /**
     * @return HasMany<AiScreening, $this>
     */
    public function aiScreenings(): HasMany
    {
        return $this->hasMany(AiScreening::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Derive the intake status from the documents: parsing while any document
     * is pending, queued once at least one has text, failed when none has.
     */
    public function refreshIntakeStatus(): void
    {
        DB::transaction(function (): void {
            $application = self::query()->lockForUpdate()->findOrFail($this->id);

            if (! in_array($application->status, self::INTAKE_STATUSES, true)) {
                return;
            }

            $statuses = $application->documents()->pluck('parsing_status');

            $application->update(['status' => match (true) {
                $statuses->contains('pending') => 'parsing',
                $statuses->contains('success') => 'queued',
                default => 'failed',
            }]);
        });

        $this->refresh();
    }

    /**
     * Record the recruiter's hiring decision and log the status change.
     *
     * Returns false without changing anything while intake or AI screening
     * still owns the status. Recording the same decision again only updates
     * the notes and writes no log.
     */
    public function recordDecision(string $decision, User $reviewer, ?string $notes): bool
    {
        $recorded = DB::transaction(function () use ($decision, $reviewer, $notes): bool {
            $application = self::query()->lockForUpdate()->findOrFail($this->id);

            if (! in_array($application->status, self::DECIDABLE_STATUSES, true)) {
                return false;
            }

            $previousStatus = $application->status;

            $application->update([
                'status' => $decision,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer->id,
                'notes' => $notes,
            ]);

            if ($previousStatus !== $decision) {
                $application->activityLogs()->create([
                    'user_id' => $reviewer->id,
                    'action' => 'status_changed',
                    'description' => "Status changed from {$previousStatus} to {$decision}.",
                    'meta' => ['from' => $previousStatus, 'to' => $decision],
                ]);
            }

            return true;
        });

        $this->refresh();

        return $recorded;
    }

    /**
     * The text of every parsed document as one string, for AI prompts.
     *
     * A single document is returned as is. Several documents are joined under
     * section titles, and the character budget is shared so that a long
     * document cannot push the others out. Uses the loaded documents relation.
     */
    public function combinedDocumentText(int $maxCharacters): string
    {
        $order = array_keys(self::DOCUMENT_SECTIONS);

        $documents = $this->documents
            ->filter(fn (ApplicationDocument $document): bool => $document->parsing_status === 'success' && filled($document->parsed_text))
            ->sortBy(fn (ApplicationDocument $document): array => [
                array_search($document->type, $order, true) === false ? count($order) : array_search($document->type, $order, true),
                $document->id,
            ])
            ->values();

        if ($documents->count() <= 1) {
            return mb_substr((string) $documents->first()?->parsed_text, 0, $maxCharacters);
        }

        $titles = $documents->map(fn (ApplicationDocument $document): string => '=== '
            .(self::DOCUMENT_SECTIONS[$document->type] ?? self::DOCUMENT_SECTIONS['other'])
            ." ({$document->file_name}) ===");

        $remaining = max(0, $maxCharacters - $titles->sum(fn (string $title): int => mb_strlen($title) + 3));
        $lengths = $documents->map(fn (ApplicationDocument $document): int => mb_strlen($document->parsed_text))->sort();
        $budgets = [];
        $left = $lengths->count();

        foreach ($lengths as $index => $length) {
            $budgets[$index] = min($length, intdiv($remaining, $left));
            $remaining -= $budgets[$index];
            $left--;
        }

        return $documents
            ->map(fn (ApplicationDocument $document, int $index): string => $titles[$index]."\n".mb_substr($document->parsed_text, 0, $budgets[$index]))
            ->implode("\n\n");
    }
}
