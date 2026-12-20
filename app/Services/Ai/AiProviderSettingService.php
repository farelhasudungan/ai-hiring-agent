<?php

namespace App\Services\Ai;

use App\Models\AiProviderSetting;
use App\Models\Company;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Exceptions\EmptyAiResponseException;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AiProviderSettingService
{
    public function __construct(private AiProviderManager $providers) {}

    /**
     * Adds a provider to the company, or updates `$existing`. A null API key
     * keeps the stored one.
     *
     * @throws DomainException when no API key exists yet.
     */
    public function save(Company $company, string $provider, string $model, ?string $apiKey, ?AiProviderSetting $existing = null): AiProviderSetting
    {
        $apiKey = $apiKey ?: $existing?->api_key;

        if ($apiKey === null) {
            throw new DomainException('An API key is required.');
        }

        $attributes = ['provider' => $provider, 'model' => $model, 'api_key' => $apiKey];

        if ($existing === null) {
            $maxCustom = (int) $company->aiProviderSettings()->max('position');
            $defaultPos = $this->providers->defaultSetting() !== null ? (int) ($company->default_ai_position ?? 0) : 0;
            $nextPosition = max($maxCustom, $defaultPos) + 1;

            return $company->aiProviderSettings()->create([
                ...$attributes,
                'position' => $nextPosition,
            ]);
        }

        $existing->update($attributes);

        return $existing;
    }

    /**
     * Moves a custom provider (or the server default provider when `$setting` is null)
     * one step up or down in the company's unified failover order.
     */
    public function move(Company $company, ?AiProviderSetting $setting, string $direction): void
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw new InvalidArgumentException("Invalid reorder direction [{$direction}].");
        }

        DB::transaction(function () use ($company, $setting, $direction): void {
            $lockedCompany = Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();
            $custom = $lockedCompany->aiProviderSettings()->lockForUpdate()->get()->all();
            $default = $this->providers->defaultSetting((int) ($lockedCompany->default_ai_position ?? 0));

            $items = $custom;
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

            $currentIndex = false;
            foreach ($items as $idx => $item) {
                if ($setting === null && ! $item->exists) {
                    $currentIndex = $idx;
                    break;
                }

                if ($setting !== null && $item->exists && $item->is($setting)) {
                    $currentIndex = $idx;
                    break;
                }
            }

            if ($currentIndex === false) {
                return;
            }

            $targetIndex = $direction === 'up' ? $currentIndex - 1 : $currentIndex + 1;

            if ($targetIndex < 0 || $targetIndex >= count($items)) {
                return;
            }

            [$items[$currentIndex], $items[$targetIndex]] = [$items[$targetIndex], $items[$currentIndex]];

            foreach ($items as $index => $item) {
                $newPosition = $index + 1;

                if ($item->exists) {
                    $item->update(['position' => $newPosition]);
                } else {
                    $lockedCompany->default_ai_position = $newPosition;
                    $lockedCompany->save();
                }
            }
        });
    }

    /**
     * Sends a tiny prompt to prove the key and model work.
     *
     * @throws AiProviderException
     */
    public function testConnection(string $provider, string $model, string $apiKey): void
    {
        try {
            $this->providers->driver($provider)->complete('', 'Reply with the single word OK.', $model, $apiKey, 64);
        } catch (EmptyAiResponseException) {
            // Reasoning models may spend the whole token budget thinking; the provider still accepted key and model.
        }
    }

    /**
     * Asks the provider which models this key can use.
     *
     * @return list<string>
     *
     * @throws AiProviderException
     */
    public function availableModels(string $provider, string $apiKey): array
    {
        return $this->providers->driver($provider)->listModels($apiKey);
    }
}
