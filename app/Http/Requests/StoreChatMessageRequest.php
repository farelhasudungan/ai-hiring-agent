<?php

namespace App\Http\Requests;

use App\Services\Ai\AiProviderManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreChatMessageRequest extends FormRequest
{
    public const MAX_LENGTH = 1000;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('conversation')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $allowDefault = $this->input('ai_setting_id') === AiProviderManager::DEFAULT_KEY
            && app(AiProviderManager::class)->defaultSetting() !== null;

        return [
            'message' => ['required', 'string', 'max:'.self::MAX_LENGTH],
            'ai_setting_id' => $allowDefault
                ? ['nullable', 'in:'.AiProviderManager::DEFAULT_KEY]
                : ['nullable', 'integer', Rule::exists('ai_provider_settings', 'id')->where('company_id', $this->user()?->company_id)],
        ];
    }
}
