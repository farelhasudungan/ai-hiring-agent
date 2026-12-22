<?php

namespace App\Services\Ai;

use App\Models\AiProviderSetting;
use App\Models\Company;
use App\Services\Ai\Data\AiResponse;
use App\Services\Ai\Data\AiTool;
use App\Services\Ai\Data\AiToolResponse;
use App\Services\Ai\Data\ChatTurn;
use App\Services\Ai\Exceptions\AiProviderException;
use Closure;
use DomainException;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Entry point for AI features: runs a prompt with the providers the company
 * configured. When a provider fails, the next configured one is tried.
 */
class AiService
{
    /**
     * Set when the last call was answered by a provider other than the first
     * one tried: the setting that failed first and the one that answered.
     *
     * @var array{from: AiProviderSetting, to: AiProviderSetting}|null
     */
    private ?array $lastFallback = null;

    public function __construct(private AiProviderManager $providers) {}

    /**
     * Whether the last call had to switch provider, and to which one.
     *
     * @return array{from: AiProviderSetting, to: AiProviderSetting}|null
     */
    public function lastFallback(): ?array
    {
        return $this->lastFallback;
    }

    /**
     * @throws DomainException when the company has not configured an AI provider.
     * @throws AiProviderException when every configured provider fails.
     */
    public function complete(Company $company, string $systemPrompt, string $userPrompt, int $maxTokens = 1024): AiResponse
    {
        return $this->withFailover(
            $this->settingsFor($company),
            fn (AiProviderSetting $setting): AiResponse => $this->providers
                ->driver($setting->provider)
                ->complete($systemPrompt, $userPrompt, $setting->model, $setting->api_key, $maxTokens),
        );
    }

    /**
     * Streams the answer in text chunks. The setting check runs immediately,
     * the vendor call starts when the generator is first iterated. A provider
     * is only replaced while no chunk has been sent yet, so one answer never
     * mixes two providers.
     *
     * @return Generator<int, string>
     *
     * @throws DomainException when the company has not configured an AI provider.
     * @throws AiProviderException when every provider fails before the first chunk, or the provider fails mid-answer.
     */
    public function stream(Company $company, string $systemPrompt, string $userPrompt, int $maxTokens = 1024, int|string|null $preferredSettingId = null): Generator
    {
        return $this->streamWithFailover($this->settingsFor($company, $preferredSettingId), $systemPrompt, $userPrompt, $maxTokens);
    }

    /**
     * Runs one tool-using round. The preferred setting is tried first.
     *
     * @param  list<ChatTurn>  $turns
     * @param  list<AiTool>  $tools
     *
     * @throws DomainException when the company has not configured an AI provider.
     * @throws AiProviderException when every configured provider fails.
     */
    public function chat(Company $company, string $systemPrompt, array $turns, array $tools, int $maxTokens = 1024, int|string|null $preferredSettingId = null): AiToolResponse
    {
        return $this->withFailover(
            $this->settingsFor($company, $preferredSettingId),
            fn (AiProviderSetting $setting): AiToolResponse => $this->providers
                ->driver($setting->provider)
                ->chat($systemPrompt, $turns, $tools, $setting->model, $setting->api_key, $maxTokens),
        );
    }

    public function defaultModelFor(Company $company): string
    {
        return $this->providers->orderedSettingsFor($company)->first()?->model ?? 'unconfigured';
    }

    /**
     * The providers in the order they are tried: an explicit preferred setting
     * first, then the company's ordered list. When a company puts its own
     * provider ahead of the server default, the default is excluded from
     * automatic failover so candidate data is not sent there unasked.
     *
     * @return Collection<int, AiProviderSetting>
     *
     * @throws DomainException when the company has not configured an AI provider.
     */
    private function settingsFor(Company $company, int|string|null $preferredSettingId = null): Collection
    {
        $ordered = $this->providers->orderedSettingsFor($company);

        if ($ordered->isEmpty()) {
            throw new DomainException('Your company has not configured an AI provider yet.');
        }

        $active = $ordered->first()->exists
            ? $ordered->filter(fn (AiProviderSetting $setting): bool => $setting->exists)->values()
            : $ordered;

        $preferred = match (true) {
            $preferredSettingId === AiProviderManager::DEFAULT_KEY => $ordered->first(
                fn (AiProviderSetting $setting): bool => ! $setting->exists,
            ),
            is_numeric($preferredSettingId) => $active->first(
                fn (AiProviderSetting $setting): bool => $setting->exists && $setting->id === (int) $preferredSettingId,
            ),
            default => null,
        };

        return $preferred === null
            ? $active->values()
            : $active->reject(fn (AiProviderSetting $setting): bool => $setting === $preferred)->prepend($preferred)->values();
    }

    /**
     * @template TResult
     *
     * @param  Collection<int, AiProviderSetting>  $settings
     * @param  Closure(AiProviderSetting): TResult  $call
     * @return TResult
     *
     * @throws AiProviderException the last failure when every provider failed.
     */
    private function withFailover(Collection $settings, Closure $call): mixed
    {
        $failure = null;
        $firstFailed = null;
        $this->lastFallback = null;

        foreach ($settings as $setting) {
            try {
                $result = $call($setting);
                $this->lastFallback = $firstFailed === null ? null : ['from' => $firstFailed, 'to' => $setting];

                return $result;
            } catch (AiProviderException $exception) {
                $failure = $exception;
                $firstFailed ??= $setting;
                $this->reportFallback($setting, $exception);
            }
        }

        throw $failure;
    }

    /**
     * @param  Collection<int, AiProviderSetting>  $settings
     * @return Generator<int, string>
     */
    private function streamWithFailover(Collection $settings, string $systemPrompt, string $userPrompt, int $maxTokens): Generator
    {
        $failure = null;
        $firstFailed = null;
        $this->lastFallback = null;

        foreach ($settings as $setting) {
            $started = false;

            try {
                $chunks = $this->providers
                    ->driver($setting->provider)
                    ->stream($systemPrompt, $userPrompt, $setting->model, $setting->api_key, $maxTokens);

                foreach ($chunks as $chunk) {
                    if (! $started) {
                        $this->lastFallback = $firstFailed === null ? null : ['from' => $firstFailed, 'to' => $setting];
                    }

                    $started = true;

                    yield $chunk;
                }

                return;
            } catch (AiProviderException $exception) {
                if ($started) {
                    throw $exception;
                }

                $failure = $exception;
                $firstFailed ??= $setting;
                $this->reportFallback($setting, $exception);
            }
        }

        throw $failure;
    }

    private function reportFallback(AiProviderSetting $setting, AiProviderException $exception): void
    {
        Log::warning('AI provider failed, trying the next one.', [
            'company_id' => $setting->company_id,
            'setting_id' => $setting->id,
            'provider' => $setting->provider,
            'model' => $setting->model,
            'error' => $exception->getMessage(),
        ]);
    }
}
