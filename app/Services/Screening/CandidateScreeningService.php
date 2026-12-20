<?php

namespace App\Services\Screening;

use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Services\Ai\AiService;
use App\Services\Screening\Exceptions\InvalidScreeningResponseException;
use DomainException;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CandidateScreeningService
{
    /**
     * Reasoning models count their thinking against this limit, so it leaves
     * room for the thinking as well as the JSON answer.
     */
    public const MAX_RESPONSE_TOKENS = 8000;

    public function __construct(
        private AiService $ai,
        private ScreeningPromptBuilder $prompts,
        private ScreeningResultParser $parser,
    ) {}

    /**
     * Sends the job requirements and every parsed candidate document (resume,
     * cover letter, sheet data, ...) to the company's AI and stores
     * the outcome. The raw AI reply is always kept as Markdown, even when it
     * cannot be parsed.
     *
     * @throws DomainException when the company has no AI provider.
     * @throws InvalidScreeningResponseException when the reply lacks the core fields.
     * @throws RuntimeException when there is no parsed resume text.
     */
    public function screen(Application $application): AiScreening
    {
        $application->load(['documents' => fn ($documents) => $documents
            ->where('parsing_status', 'success')
            ->whereNotNull('parsed_text')
            ->latest('id')]);

        $document = $application->documents->firstWhere('type', 'resume') ?? $application->documents->first();

        if (! $document instanceof ApplicationDocument) {
            throw new RuntimeException('The application has no parsed resume text.');
        }

        $startedAt = now();
        $userPrompt = $this->prompts->userPrompt(
            $application,
            $application->combinedDocumentText(ScreeningPromptBuilder::MAX_RESUME_CHARACTERS),
        );

        $screening = AiScreening::create([
            'application_id' => $application->id,
            'job_id' => $application->job_id,
            'document_id' => $document->id,
            'model_name' => $application->company->activeAiProviderSettings()->first()?->model ?? 'unconfigured',
            'status' => 'running',
            'prompt_text' => $userPrompt,
            'started_at' => $startedAt,
        ]);

        $application->update(['status' => 'analyzing', 'latest_ai_status' => 'running']);

        try {
            $response = $this->ai->complete($application->company, $this->prompts->systemPrompt(), $userPrompt, self::MAX_RESPONSE_TOKENS);

            $path = $screening->summaryPathForStorage();
            Storage::disk('local')->put($path, $response->text);
            $screening->update(['model_name' => $response->model, 'summary_path' => $path, 'raw_response' => $response->text]);

            if ($response->truncated) {
                throw new InvalidScreeningResponseException('The AI reply was cut off because it reached the token limit.');
            }

            $result = $this->parser->parse($response->text);
        } catch (Throwable $exception) {
            $screening->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'completed_at' => now(),
                'duration_ms' => (int) $startedAt->diffInMilliseconds(now()),
            ]);

            throw $exception;
        }

        $screening->update([
            'status' => 'success',
            'match_score' => $result->score,
            'recommendation' => $result->recommendation,
            'parsed_response' => $result->payload,
            'matched_skills' => $result->matchedSkills,
            'missing_skills' => $result->missingSkills,
            'risk_flags' => $result->riskFlags,
            'candidate_skills' => $result->candidateSkills,
            'experience_years' => $result->experienceYears,
            'education_level' => $result->educationLevel,
            'completed_at' => now(),
            'duration_ms' => (int) $startedAt->diffInMilliseconds(now()),
        ]);

        $application->update([
            'full_name' => $application->full_name ?: $result->candidate['full_name'],
            'email' => $application->email ?: $result->candidate['email'],
            'phone' => $application->phone ?: $result->candidate['phone'],
            'status' => 'scored',
            'latest_match_score' => $result->score,
            'latest_ai_status' => 'success',
            'latest_ai_at' => now(),
        ]);

        return $screening;
    }
}
