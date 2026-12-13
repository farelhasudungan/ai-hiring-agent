<?php

namespace App\Http\Requests;

use App\Models\AiProviderSetting;
use App\Services\Ai\AiProviderManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class UpdateAiSettingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', AiProviderSetting::class) ?? false;
    }

    /**
     * The masked placeholder means the user did not type a new key.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('api_key') === AiProviderSetting::KEY_MASK) {
            $this->merge(['api_key' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'setting' => ['nullable', 'integer', $this->ownSettingRule()],
            'provider' => ['required', 'string', Rule::in(app(AiProviderManager::class)->names())],
            'model' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/'],
            'api_key' => [$this->filled('setting') ? 'nullable' : 'required', 'string', 'max:500'],
        ];
    }

    /**
     * The existing setting being edited, if any.
     */
    public function existingSetting(): ?AiProviderSetting
    {
        return $this->filled('setting') ? $this->user()->company->aiProviderSettings()->find($this->integer('setting')) : null;
    }

    private function ownSettingRule(): Exists
    {
        return Rule::exists('ai_provider_settings', 'id')->where('company_id', $this->user()->company_id);
    }
}
