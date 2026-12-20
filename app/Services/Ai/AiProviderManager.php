<?php

namespace App\Services\Ai;

use App\Models\AiProviderSetting;
use App\Models\Company;
use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class AiProviderManager
{
    public const DEFAULT_KEY = 'default';

    /**
     * @return array<string, array{label: string, driver: class-string<AiProvider>, base_url: string, models_require_key: bool, fallback_models: list<string>}>
     */
    public function providers(): array
    {
        return config('ai.providers');
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->providers());
    }

    public function driver(string $provider): AiProvider
    {
        $config = $this->providers()[$provider] ?? throw new InvalidArgumentException("Unknown AI provider [{$provider}].");

        return new $config['driver']($config['base_url']);
    }

    /**
     * Whether the vendor refuses to list its models without an API key.
     */
    public function modelsRequireKey(string $provider): bool
    {
        return $this->providers()[$provider]['models_require_key'] ?? true;
    }

    /**
     * Server-managed default AI provider from environment variables, if configured.
     */
    public function defaultSetting(?int $position = null): ?AiProviderSetting
    {
        $provider = trim((string) config('ai.default.provider', ''));
        $model = trim((string) config('ai.default.model', ''));
        $apiKey = trim((string) config('ai.default.api_key', ''));

        if ($provider === '' || $model === '' || $apiKey === '' || ! isset($this->providers()[$provider])) {
            return null;
        }

        $setting = new AiProviderSetting;
        $setting->forceFill([
            'provider' => $provider,
            'model' => $model,
            'api_key' => $apiKey,
            'position' => $position ?? 0,
        ]);

        return $setting;
    }

    /**
     * Unified, ordered list of custom company providers and the server default
     * provider (if configured in .env), respecting each company's chosen order.
     *
     * @return Collection<int, AiProviderSetting>
     */
    public function orderedSettingsFor(Company $company): Collection
    {
        $items = $company->aiProviderSettings()->get()->all();
        $default = $this->defaultSetting((int) ($company->default_ai_position ?? 0));

        if ($default !== null) {
            $items[] = $default;
        }

        usort($items, static function (AiProviderSetting $a, AiProviderSetting $b): int {
            $posCompare = ((int) $a->position) <=> ((int) $b->position);

            if ($posCompare !== 0) {
                return $posCompare;
            }

            if ($a->exists !== $b->exists) {
                return $a->exists ? 1 : -1;
            }

            return ((int) $a->id) <=> ((int) $b->id);
        });

        return collect($items)->values();
    }
}
