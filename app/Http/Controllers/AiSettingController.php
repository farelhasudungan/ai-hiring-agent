<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListAiModelsRequest;
use App\Http\Requests\UpdateAiSettingRequest;
use App\Models\AiProviderSetting;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\AiProviderSettingService;
use App\Services\Ai\Exceptions\AiProviderException;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AiSettingController extends Controller
{
    public function edit(Request $request, AiProviderManager $providers): View
    {
        Gate::authorize('view', AiProviderSetting::class);

        $company = $request->user()->company;
        $settings = $company->aiProviderSettings()->get();
        $orderedProviders = $providers->orderedSettingsFor($company);
        $editing = $settings->firstWhere('id', $request->integer('edit') ?: (int) old('setting'));

        return view('settings.ai', [
            'settings' => $settings,
            'orderedProviders' => $orderedProviders,
            'editing' => $editing,
            'isAdding' => $editing === null && ($request->boolean('add') || old('provider') !== null || session()->has('connection_status')),
            'providers' => $providers->providers(),
            'defaultProvider' => $providers->defaultSetting((int) ($company->default_ai_position ?? 0)),
        ]);
    }

    public function update(UpdateAiSettingRequest $request, AiProviderSettingService $settings): RedirectResponse
    {
        try {
            $settings->save(
                $request->user()->company,
                $request->validated('provider'),
                $request->validated('model'),
                $request->validated('api_key'),
                $request->existingSetting(),
            );
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['api_key' => $exception->getMessage()]);
        }

        return redirect()->route('settings.ai.edit')->with('status', 'AI settings saved.');
    }

    public function destroy(Request $request, AiProviderSetting $setting): RedirectResponse
    {
        Gate::authorize('update', AiProviderSetting::class);
        abort_unless($setting->company_id === $request->user()->company_id, 404);

        $setting->delete();

        return redirect()->route('settings.ai.edit')->with('status', 'AI provider removed.');
    }

    public function reorder(Request $request, AiProviderSetting $setting, AiProviderSettingService $settings): RedirectResponse
    {
        Gate::authorize('update', AiProviderSetting::class);
        abort_unless($setting->company_id === $request->user()->company_id, 404);

        $validated = $request->validate([
            'direction' => ['required', 'string', 'in:up,down'],
        ]);

        $settings->move($request->user()->company, $setting, $validated['direction']);

        return redirect()->route('settings.ai.edit')->with('status', 'AI provider order updated.');
    }

    public function reorderDefault(Request $request, AiProviderSettingService $settings, AiProviderManager $providers): RedirectResponse
    {
        Gate::authorize('update', AiProviderSetting::class);
        abort_if($providers->defaultSetting() === null, 404);

        $validated = $request->validate([
            'direction' => ['required', 'string', 'in:up,down'],
        ]);

        $settings->move($request->user()->company, null, $validated['direction']);

        return redirect()->route('settings.ai.edit')->with('status', 'AI provider order updated.');
    }

    public function test(UpdateAiSettingRequest $request, AiProviderSettingService $settings): RedirectResponse
    {
        $apiKey = $request->validated('api_key') ?: $request->existingSetting()?->api_key;

        if ($apiKey === null) {
            throw ValidationException::withMessages(['api_key' => 'An API key is required.']);
        }

        $retained = $request->validated('api_key') ? ['retained_api_key' => Crypt::encryptString($request->validated('api_key'))] : [];
        $query = $request->existingSetting()
            ? ['edit' => $request->existingSetting()->id]
            : ['add' => 1];

        try {
            $settings->testConnection($request->validated('provider'), $request->validated('model'), $apiKey);
        } catch (AiProviderException $exception) {
            return redirect()->route('settings.ai.edit', $query)
                ->withInput($request->except('api_key'))
                ->with($retained)
                ->withErrors(['api_key' => $exception->getMessage()]);
        }

        return redirect()->route('settings.ai.edit', $query)
            ->withInput($request->except('api_key'))
            ->with($retained)
            ->with('connection_status', 'Connection successful. Remember to save your settings.');
    }

    /**
     * Lists the models the provider offers for the typed or stored API key.
     */
    public function models(ListAiModelsRequest $request, AiProviderSettingService $settings, AiProviderManager $providers): JsonResponse
    {
        $apiKey = $request->validated('api_key') ?: $request->existingSetting()?->api_key;

        if ($apiKey === null && $providers->modelsRequireKey($request->validated('provider'))) {
            throw ValidationException::withMessages(['api_key' => 'Enter an API key to load models.']);
        }

        try {
            $apiKey ??= '';
            $models = $settings->availableModels($request->validated('provider'), $apiKey);
        } catch (AiProviderException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['models' => $models]);
    }
}
