<?php

namespace App\Services\Ai\Providers;

/**
 * The Senopati gateway speaks the OpenAI chat completions protocol and serves
 * open models such as qwen3.
 */
class SenopatiProvider extends OpenAiProvider
{
    protected function isChatModel(string $id): bool
    {
        return ! preg_match('/(embed|whisper)/', $id);
    }

    protected function tokenLimitField(): string
    {
        return 'max_tokens';
    }

    /**
     * Its reasoning models think by default, which counts against the token
     * limit and can leave the answer empty or cut off.
     */
    protected function extraPayload(): array
    {
        return ['reasoning_effort' => 'none'];
    }
}
