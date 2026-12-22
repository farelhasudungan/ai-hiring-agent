<?php

namespace App\Services\Screening;

use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Services\Ai\AiService;
use App\Services\Screening\Exceptions\InvalidScreeningResponseException;
use DomainException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
     * Runs the 3-agent screening pipeline (`ResumeParserAgent` -> `CandidateScoringAgent`
     * -> `HiringRecommendationAgent`) and persists real-time `pipeline_trace` progress
     * after every stage transition so the Job Analyzer UI reflects live progress.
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
        $stage1Start = microtime(true);

        $trace = [
            [
                'key' => 'resume_parser',
                'agent' => 'ResumeParserAgent',
                'tool' => 'parse_documents',
                'label' => 'Extract and consolidate resume documents',
                'status' => 'running',
                'duration_ms' => null,
                'summary' => 'Reading parsed candidate documents…',
            ],
            [
                'key' => 'candidate_scoring',
                'agent' => 'CandidateScoringAgent',
                'tool' => 'evaluate_rubric',
                'label' => 'Evaluate match against job requirements',
                'status' => 'pending',
                'duration_ms' => null,
                'summary' => 'Waiting for document extraction',
            ],
            [
                'key' => 'hiring_recommendation',
                'agent' => 'HiringRecommendationAgent',
                'tool' => 'synthesize_recommendation',
                'label' => 'Synthesize score, skill gaps, and recommendation',
                'status' => 'pending',
                'duration_ms' => null,
                'summary' => 'Waiting for rubric evaluation',
            ],
        ];

        $screening = AiScreening::create([
            'application_id' => $application->id,
            'job_id' => $application->job_id,
            'document_id' => $document->id,
            'model_name' => $this->ai->defaultModelFor($application->company),
            'status' => 'running',
            'prompt_text' => '',
            'pipeline_trace' => $trace,
            'started_at' => $startedAt,
        ]);

        $application->update(['status' => 'analyzing', 'latest_ai_status' => 'running']);
        $activeStageIndex = 0;

        try {
            // Stage 1: ResumeParserAgent — consolidate candidate documents & build prompt payload.
            $combinedText = $application->combinedDocumentText(ScreeningPromptBuilder::MAX_RESUME_CHARACTERS);
            $userPrompt = $this->prompts->userPrompt($application, $combinedText);
            $stage1Ms = max(1, (int) round((microtime(true) - $stage1Start) * 1000));

            $docCount = $application->documents->count();
            $trace[0]['status'] = 'success';
            $trace[0]['duration_ms'] = $stage1Ms;
            $trace[0]['summary'] = sprintf(
                'Consolidated %d %s (%s chars).',
                $docCount,
                $docCount === 1 ? 'document' : 'documents',
                number_format(mb_strlen($combinedText)),
            );

            // Stage 2: CandidateScoringAgent — evaluate candidate via AI provider.
            $activeStageIndex = 1;
            $stage2Start = microtime(true);
            $trace[1]['status'] = 'running';
            $trace[1]['summary'] = 'Evaluating criteria with '.$screening->model_name.'…';

            $screening->update([
                'prompt_text' => $userPrompt,
                'pipeline_trace' => $trace,
            ]);

            $response = $this->ai->complete($application->company, $this->prompts->systemPrompt(), $userPrompt, self::MAX_RESPONSE_TOKENS);
            $stage2Ms = max(1, (int) round((microtime(true) - $stage2Start) * 1000));

            $path = $screening->summaryPathForStorage();
            Storage::disk('local')->put($path, $response->text);

            $trace[1]['status'] = 'success';
            $trace[1]['duration_ms'] = $stage2Ms;
            $trace[1]['summary'] = "Evaluation completed by {$response->model}.";

            if ($response->reasoning !== null && trim($response->reasoning) !== '') {
                $trace[1]['reasoning'] = trim($response->reasoning);
            }

            // Stage 3: HiringRecommendationAgent — parse & synthesize structured score + recommendation.
            $activeStageIndex = 2;
            $stage3Start = microtime(true);
            $trace[2]['status'] = 'running';
            $trace[2]['summary'] = 'Validating score, matched skills, and risk flags…';

            $screening->update([
                'model_name' => $response->model,
                'summary_path' => $path,
                'raw_response' => $response->text,
                'pipeline_trace' => $trace,
            ]);

            if ($response->truncated) {
                throw new InvalidScreeningResponseException('The AI reply was cut off because it reached the token limit.');
            }

            $result = $this->parser->parse($response->text);
            $stage3Ms = max(1, (int) round((microtime(true) - $stage3Start) * 1000));

            $trace[2]['status'] = 'success';
            $trace[2]['duration_ms'] = $stage3Ms;
            $trace[2]['summary'] = sprintf(
                'Score %d/100 (%s) · %d matched, %d missing skills.',
                $result->score,
                str_replace('_', ' ', $result->recommendation),
                count($result->matchedSkills),
                count($result->missingSkills),
            );
        } catch (Throwable $exception) {
            $trace[$activeStageIndex]['status'] = 'failed';
            $trace[$activeStageIndex]['summary'] = Str::limit($exception->getMessage() ?: 'Stage failed to complete.', 180);

            $screening->update([
                'status' => 'failed',
                'pipeline_trace' => $trace,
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
            'pipeline_trace' => $trace,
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
