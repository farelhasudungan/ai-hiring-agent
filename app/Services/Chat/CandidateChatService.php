<?php

namespace App\Services\Chat;

use App\Models\Application;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\AiService;
use App\Services\Ai\Data\ChatTurn;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Chat\Tools\ChatToolContext;
use App\Services\Chat\Tools\ChatToolRegistry;
use Generator;

/**
 * Answers a recruiter's question with an agent loop: the AI calls tools to
 * read candidate data, then the final answer is streamed. Candidates shown as
 * cards come from tool results only, never from what the AI writes.
 */
class CandidateChatService
{
    public const MAX_STEPS = 5;

    public const STEP_MAX_TOKENS = 1500;

    public const ANSWER_MAX_TOKENS = 1200;

    public const MAX_CARDS = 8;

    public const MAX_TOOL_RESULT_CHARACTERS = 12000;

    public function __construct(
        private AiService $ai,
        private ChatToolRegistry $tools,
        private CandidateChatPromptBuilder $prompts,
    ) {}

    /**
     * Yields events in order: `tool` per tool call, `candidates` once, many
     * `chunk`, then `done`. The assistant message is stored only after the
     * whole answer arrived. The preferred setting is tried first; the other
     * configured providers take over when it fails.
     *
     * @return Generator<int, array{event: string, data: array<string, mixed>}>
     *
     * @throws AiProviderException
     */
    public function respond(ChatConversation $conversation, ChatMessage $question, int|string|null $preferredSettingId = null): Generator
    {
        $company = $conversation->company;
        $history = $conversation->messages()
            ->where('id', '<', $question->id)
            ->latest('id')
            ->limit(CandidateChatPromptBuilder::HISTORY_MESSAGES)
            ->get()
            ->reverse()
            ->values();

        $turns = $history
            ->map(fn (ChatMessage $message): ChatTurn => $message->role === ChatMessage::ROLE_ASSISTANT
                ? ChatTurn::assistant($message->content)
                : ChatTurn::user($message->content))
            ->push(ChatTurn::user($question->content))
            ->all();

        $context = new ChatToolContext($company, $conversation->job_id);
        $system = $this->prompts->agentSystemPrompt($conversation->job?->title);

        $startedAt = microtime(true);
        $gathered = [];
        $toolLog = [];
        $applicationIds = [];
        $directAnswer = null;
        $toolStep = 0;

        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            $response = $this->ai->chat($company, $system, $turns, $this->tools->definitions(), self::STEP_MAX_TOKENS, $preferredSettingId);

            if ($event = $this->fallbackEvent($preferredSettingId)) {
                yield $event;
            }

            $stepReasoning = $response->reasoning !== null && trim($response->reasoning) !== ''
                ? trim($response->reasoning)
                : null;

            if ($stepReasoning !== null) {
                yield ['event' => 'reasoning', 'data' => [
                    'step' => $step + 1,
                    'text' => $stepReasoning,
                ]];
            }

            if (! $response->wantsTools()) {
                $directAnswer = $response->text;

                if ($stepReasoning !== null) {
                    $toolLog[] = [
                        'type' => 'reasoning',
                        'content' => $stepReasoning,
                    ];
                }

                break;
            }

            $turns[] = $response->toTurn();

            foreach ($response->toolCalls as $callIndex => $call) {
                $toolStep++;
                $tool = $this->tools->find($call->name);
                $label = $tool?->label() ?? 'Working…';
                $agent = $this->agentNameForTool($call->name);

                yield ['event' => 'tool', 'data' => [
                    'type' => 'tool',
                    'step' => $toolStep,
                    'agent' => $agent,
                    'name' => $call->name,
                    'label' => $label,
                    'arguments' => $call->arguments,
                    'status' => 'running',
                ]];

                $toolStart = microtime(true);
                $result = $tool?->execute($context, $call->arguments)
                    ?? Tools\ChatToolResult::error("Unknown tool {$call->name}.");
                $durationMs = max(1, (int) round((microtime(true) - $toolStart) * 1000));

                $isError = isset($result->data['error']);
                $traceEntry = array_filter([
                    'type' => 'tool',
                    'step' => $toolStep,
                    'agent' => $agent,
                    'name' => $call->name,
                    'label' => $label,
                    'arguments' => $call->arguments,
                    'status' => $isError ? 'failed' : 'success',
                    'duration_ms' => $durationMs,
                    'summary' => $this->summarizeToolResult($call->name, $result->data, $result->applicationIds),
                    'reasoning' => $callIndex === 0 ? $stepReasoning : null,
                ], fn (mixed $value): bool => $value !== null);

                yield ['event' => 'tool_result', 'data' => $traceEntry];

                $encoded = mb_substr(json_encode($result->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}', 0, self::MAX_TOOL_RESULT_CHARACTERS);

                $turns[] = ChatTurn::toolResult($call->id, $call->name, $encoded);
                $gathered[] = ['tool' => $call->name, 'arguments' => $call->arguments, 'result' => $encoded];
                $toolLog[] = $traceEntry;
                $applicationIds = [...$applicationIds, ...$result->applicationIds];
            }
        }

        $applicationIds = array_slice(array_values(array_unique($applicationIds)), 0, self::MAX_CARDS);

        yield ['event' => 'candidates', 'data' => ['candidates' => $this->cards($conversation, $applicationIds)]];

        $answer = '';

        // A direct reply is already complete, so it is replayed in pieces instead of asking again.
        $replayed = $directAnswer !== null && $gathered === [];
        $streamChecked = $replayed;
        $chunks = $replayed
            ? mb_str_split($directAnswer, 24)
            : $this->ai->stream(
                $company,
                $this->prompts->answerSystemPrompt(),
                $this->prompts->answerUserPrompt($question->content, $history, $gathered),
                self::ANSWER_MAX_TOKENS,
                $preferredSettingId,
            );

        foreach ($chunks as $chunk) {
            if (! $streamChecked) {
                $streamChecked = true;

                if ($event = $this->fallbackEvent($preferredSettingId)) {
                    yield $event;
                }
            }

            $answer .= $chunk;

            yield ['event' => 'chunk', 'data' => ['text' => $chunk]];
        }

        $workedMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));

        if ($toolLog !== []) {
            $toolLog = array_map(
                fn (array $entry): array => [...$entry, 'worked_ms' => $workedMs],
                $toolLog,
            );
        }

        $conversation->messages()->create([
            'role' => ChatMessage::ROLE_ASSISTANT,
            'content' => $answer,
            'tool_calls' => $toolLog,
            'candidate_ids' => $applicationIds,
        ]);
        $conversation->touch();

        yield ['event' => 'done', 'data' => ['worked_ms' => $workedMs]];
    }

    /**
     * Builds the `fallback` event when the last AI call was answered by a
     * different provider than the one asked first, and makes that provider the
     * preferred one for the rest of the answer.
     *
     * @return array{event: string, data: array<string, mixed>}|null
     */
    private function fallbackEvent(int|string|null &$preferredSettingId): ?array
    {
        $fallback = $this->ai->lastFallback();

        if ($fallback === null) {
            return null;
        }

        $targetId = $fallback['to']->exists ? $fallback['to']->id : AiProviderManager::DEFAULT_KEY;
        $preferredSettingId = $targetId;

        return ['event' => 'fallback', 'data' => [
            'setting_id' => $targetId,
            'message' => "{$fallback['from']->label()} failed, so {$fallback['to']->label()} answered instead.",
        ]];
    }

    private function agentNameForTool(string $toolName): string
    {
        return match ($toolName) {
            'get_candidate_detail' => 'ResumeParserAgent',
            'search_candidates' => 'CandidateScoringAgent',
            'count_candidates' => 'HiringRecommendationAgent',
            default => 'HiringAgent',
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $applicationIds
     */
    private function summarizeToolResult(string $toolName, array $data, array $applicationIds): string
    {
        if (is_string($data['error'] ?? null)) {
            return $data['error'];
        }

        if ($toolName === 'count_candidates' && isset($data['total'])) {
            $total = (int) $data['total'];

            return sprintf('Counted %d matching %s', $total, $total === 1 ? 'candidate' : 'candidates');
        }

        if ($toolName === 'search_candidates') {
            $count = count($applicationIds);

            return $count > 0
                ? sprintf('Found %d matching %s', $count, $count === 1 ? 'candidate' : 'candidates')
                : 'Searched candidates — no matches found';
        }

        if ($toolName === 'get_candidate_detail') {
            $name = is_string($data['full_name'] ?? null) ? $data['full_name'] : 'candidate';

            return "Read profile and resume for {$name}";
        }

        return "Completed {$toolName}";
    }

    /**
     * @param  list<int>  $applicationIds
     * @return list<array<string, mixed>>
     */
    private function cards(ChatConversation $conversation, array $applicationIds): array
    {
        if ($applicationIds === []) {
            return [];
        }

        $applications = Application::query()
            ->where('company_id', $conversation->company_id)
            ->whereKey($applicationIds)
            ->with(['job:id,title', 'aiScreenings' => fn ($screenings) => $screenings->where('status', 'success')->latest('id')])
            ->get()
            ->keyBy('id');

        return collect($applicationIds)
            ->map(fn (int $id) => $applications->get($id))
            ->filter()
            ->map(fn (Application $application): array => $this->card($application))
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, name: string, job: ?string, score: ?int, recommendation: ?string, matched_skills: list<string>, url: string}
     */
    public function card(Application $application): array
    {
        $screening = $application->aiScreenings->first();

        return [
            'id' => $application->id,
            'name' => $application->full_name ?? 'Unknown candidate',
            'job' => $application->job?->title,
            'score' => $application->latest_match_score,
            'recommendation' => $screening?->recommendation,
            'matched_skills' => array_values($screening?->matched_skills ?? []),
            'url' => route('job-postings.candidates.show', [$application->job_id, $application]),
        ];
    }
}
