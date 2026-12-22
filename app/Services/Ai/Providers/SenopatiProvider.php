<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\Data\AiResponse;
use App\Services\Ai\Data\AiToolResponse;
use App\Services\Ai\Data\ToolCall;
use App\Services\Ai\Exceptions\AiProviderException;
use Generator;

/**
 * Senopati ITS AI speaks the OpenAI-compatible chat completions protocol and
 * may emit `<think>...</think>` reasoning blocks before the final answer.
 */
class SenopatiProvider extends OpenRouterProvider
{
    private const REASONING_TOKEN_FLOOR = 4096;

    public function complete(string $systemPrompt, string $userPrompt, string $model, string $apiKey, int $maxTokens = 1024): AiResponse
    {
        $response = parent::complete(
            $systemPrompt,
            $userPrompt,
            $model,
            $apiKey,
            $this->effectiveMaxTokens($maxTokens),
        );

        $extractedReasoning = $this->extractThinking($response->text);
        $reasoningParts = array_values(array_filter(
            [$response->reasoning, $extractedReasoning],
            fn (?string $part): bool => $part !== null && trim($part) !== '',
        ));
        $reasoning = $reasoningParts !== [] ? implode("\n\n", array_unique($reasoningParts)) : null;

        $text = $this->stripThinking($response->text);

        if ($text === '') {
            throw $response->truncated ? AiProviderException::tokenLimitReached() : AiProviderException::emptyResponse();
        }

        return new AiResponse(
            text: $text,
            model: $response->model,
            inputTokens: $response->inputTokens,
            outputTokens: $response->outputTokens,
            truncated: $response->truncated,
            reasoning: $reasoning,
        );
    }

    public function chat(string $systemPrompt, array $turns, array $tools, string $model, string $apiKey, int $maxTokens = 1024): AiToolResponse
    {
        $response = parent::chat(
            $systemPrompt,
            $turns,
            $tools,
            $model,
            $apiKey,
            $this->effectiveMaxTokens($maxTokens),
        );

        $extractedReasoning = $response->text !== null ? $this->extractThinking($response->text) : null;
        $reasoningParts = array_values(array_filter(
            [$response->reasoning, $extractedReasoning],
            fn (?string $part): bool => $part !== null && trim($part) !== '',
        ));
        $reasoning = $reasoningParts !== [] ? implode("\n\n", array_unique($reasoningParts)) : null;

        $text = $response->text !== null ? $this->stripThinking($response->text) : '';
        $toolCalls = $response->toolCalls;

        if ($toolCalls === [] && $tools !== [] && str_contains($text, '<tool_call>')) {
            [$text, $toolCalls] = $this->extractInlineToolCalls($text);
        }

        $cleanText = $text !== '' ? $text : null;

        if ($cleanText === null && $toolCalls === []) {
            throw AiProviderException::emptyResponse();
        }

        return new AiToolResponse(
            text: $cleanText,
            toolCalls: $toolCalls,
            inputTokens: $response->inputTokens,
            outputTokens: $response->outputTokens,
            reasoning: $reasoning,
        );
    }

    public function stream(string $systemPrompt, string $userPrompt, string $model, string $apiKey, int $maxTokens = 1024): Generator
    {
        $chunks = parent::stream(
            $systemPrompt,
            $userPrompt,
            $model,
            $apiKey,
            $this->effectiveMaxTokens($maxTokens),
        );

        return $this->requireChunks($this->stripThinkingFromStream($chunks));
    }

    /**
     * @return list<string>
     */
    public function listModels(string $apiKey): array
    {
        $client = $apiKey === '' ? $this->client() : $this->client()->withToken($apiKey);

        try {
            $body = $this->fetch($client, '/models');
        } catch (AiProviderException $exception) {
            if ($exception->getCode() === 404) {
                return $this->fallbackModels();
            }

            throw $exception;
        }

        $items = data_get($body, 'data');

        if (! is_array($items)) {
            $items = data_get($body, 'models', []);
        }

        $ids = collect(is_array($items) ? $items : [])
            ->map(function (mixed $item): string {
                if (! is_array($item)) {
                    return '';
                }

                $id = $item['id'] ?? $item['name'] ?? '';

                return is_string($id) ? trim($id) : '';
            })
            ->filter(fn (string $id): bool => $id !== '' && $this->isChatModel($id))
            ->all();

        $sorted = $this->sortedUnique($ids);

        return $sorted !== [] ? $sorted : $this->fallbackModels();
    }

    /**
     * Reasoning models such as Qwen 3 count `<think>` tokens against `max_tokens`,
     * while short connection probes (`maxTokens < 1000`) stay fast as requested.
     */
    private function effectiveMaxTokens(int $maxTokens): int
    {
        return $maxTokens >= 1000 ? max($maxTokens, self::REASONING_TOKEN_FLOOR) : $maxTokens;
    }

    private function extractThinking(string $text): ?string
    {
        $thoughts = [];

        if (preg_match_all('/<think\b[^>]*>([\s\S]*?)<\/think>/i', $text, $matches)) {
            foreach ($matches[1] as $match) {
                $trimmed = trim($match);
                if ($trimmed !== '') {
                    $thoughts[] = $trimmed;
                }
            }
        }

        $withoutClosed = preg_replace('/<think\b[^>]*>[\s\S]*?<\/think>/i', '', $text) ?? $text;
        if (preg_match('/<think\b[^>]*>([\s\S]*)$/i', $withoutClosed, $unclosed)) {
            $trimmed = trim($unclosed[1]);
            if ($trimmed !== '') {
                $thoughts[] = $trimmed;
            }
        }

        return $thoughts !== [] ? implode("\n\n", $thoughts) : null;
    }

    private function stripThinking(string $text): string
    {
        $withoutClosed = preg_replace('/<think\b[^>]*>[\s\S]*?<\/think>/i', '', $text) ?? $text;
        $withoutUnclosed = preg_replace('/<think\b[^>]*>[\s\S]*$/i', '', $withoutClosed) ?? $withoutClosed;

        return trim($withoutUnclosed);
    }

    /**
     * @return array{0: string, 1: list<ToolCall>}
     */
    private function extractInlineToolCalls(string $text): array
    {
        $calls = [];

        if (preg_match_all('/<tool_call>\s*(\{[\s\S]*?\})\s*<\/tool_call>/i', $text, $matches)) {
            foreach ($matches[1] as $index => $rawJson) {
                $decoded = json_decode($rawJson, true);
                $name = is_array($decoded) ? ($decoded['name'] ?? null) : null;

                if (! is_string($name) || trim($name) === '') {
                    continue;
                }

                $arguments = $decoded['arguments'] ?? [];

                if (is_string($arguments)) {
                    $arguments = json_decode($arguments, true);
                }

                $calls[] = new ToolCall(
                    id: 'call_'.$index.'_'.trim($name),
                    name: trim($name),
                    arguments: is_array($arguments) ? $arguments : [],
                );
            }
        }

        $remaining = trim(preg_replace('/<tool_call>[\s\S]*?<\/tool_call>/i', '', $text) ?? $text);

        return [$remaining, $calls];
    }

    /**
     * @param  Generator<int, string>  $chunks
     * @return Generator<int, string>
     */
    private function stripThinkingFromStream(Generator $chunks): Generator
    {
        $buffer = '';
        $inThink = false;

        foreach ($chunks as $chunk) {
            $buffer .= $chunk;

            while ($buffer !== '') {
                if ($inThink) {
                    $end = stripos($buffer, '</think>');

                    if ($end === false) {
                        $keep = $this->partialSuffixLength($buffer, '</think>');
                        $buffer = $keep > 0 ? substr($buffer, -$keep) : '';

                        break;
                    }

                    $buffer = ltrim(substr($buffer, $end + 8), "\r\n");
                    $inThink = false;

                    continue;
                }

                $start = stripos($buffer, '<think>');

                if ($start === false) {
                    $keep = $this->partialSuffixLength($buffer, '<think>');
                    $emit = $keep > 0 ? substr($buffer, 0, -$keep) : $buffer;
                    $buffer = $keep > 0 ? substr($buffer, -$keep) : '';

                    if ($emit !== '') {
                        yield $emit;
                    }

                    break;
                }

                if ($start > 0) {
                    yield substr($buffer, 0, $start);
                }

                $buffer = substr($buffer, $start + 7);
                $inThink = true;
            }
        }

        if (! $inThink && $buffer !== '') {
            yield $buffer;
        }
    }

    private function partialSuffixLength(string $text, string $tag): int
    {
        $max = min(strlen($text), strlen($tag) - 1);

        for ($length = $max; $length >= 1; $length--) {
            if (strncasecmp(substr($text, -$length), $tag, $length) === 0) {
                return $length;
            }
        }

        return 0;
    }

    /**
     * @return list<string>
     */
    private function fallbackModels(): array
    {
        $fallback = config('ai.providers.senopati.fallback_models', ['qwen3:14b']);

        return is_array($fallback) ? $this->sortedUnique($fallback) : ['qwen3:14b'];
    }
}
