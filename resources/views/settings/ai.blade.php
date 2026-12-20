@php
    $canManage = auth()->user()->can('update', \App\Models\AiProviderSetting::class);
    $setting = $editing;
    $selectedProvider = old('provider', $setting?->provider);
    $selectedModel = old('model', $setting?->model);
    $showForm = $canManage && ($editing !== null || $isAdding || $errors->any());
    $keyMask = \App\Models\AiProviderSetting::KEY_MASK;
    $retainedKey = null;
    try {
        $retainedKey = session('retained_api_key') ? \Illuminate\Support\Facades\Crypt::decryptString(session('retained_api_key')) : null;
    } catch (\Illuminate\Contracts\Encryption\DecryptException) {
    }
@endphp

<x-dashboard-layout title="AI settings">
    <section class="mx-auto flex w-full max-w-4xl flex-col gap-8" aria-labelledby="ai-settings-heading">
        <x-page-header id="ai-settings-heading" title="AI providers" eyebrow="Settings" />

        <div class="flex items-start gap-3 rounded-2xl border border-line bg-paper p-5 text-sm leading-relaxed text-muted">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand-fg"><x-icon name="shield-check" class="size-5" /></span>
            <p class="max-w-2xl pt-1.5">Add one or more AI providers. If one fails, the next one is used automatically. Requests use your own API keys, which are stored encrypted and never shown again.</p>
        </div>

        @if ($showForm)
            <form action="{{ route('settings.ai.update') }}" method="POST" class="card flex flex-col gap-8 p-6 sm:p-8">
                @csrf
                @if ($setting)<input type="hidden" name="setting" value="{{ $setting->id }}">@endif

                <div class="flex flex-col gap-6">
                    <div class="flex flex-col gap-2">
                        <label for="provider" class="flex items-center gap-2 text-sm font-medium">Provider <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="provider" name="provider" required aria-invalid="{{ $errors->has('provider') ? 'true' : 'false' }}" class="field min-h-12">
                            <option value="" @selected(! $selectedProvider) disabled>Select a provider</option>
                            @foreach ($providers as $key => $provider)
                                <option value="{{ $key }}" @selected($selectedProvider === $key)>{{ $provider['label'] }}</option>
                            @endforeach
                        </select>
                        @error('provider')<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@enderror
                    </div>

                    <div class="relative flex flex-col gap-2">
                        <span id="model-label" class="flex items-center gap-2 text-sm font-medium">Model <span class="text-danger" aria-hidden="true">*</span></span>
                        <input type="hidden" id="model" name="model" value="{{ $selectedModel }}">
                        <button type="button" id="model-button" aria-haspopup="listbox" aria-expanded="false" aria-controls="model-list" aria-labelledby="model-label model-button" aria-invalid="{{ $errors->has('model') ? 'true' : 'false' }}" class="field group flex min-h-12 items-center justify-between gap-4 text-left disabled:cursor-wait disabled:opacity-60">
                            <span id="model-value" class="truncate">{{ $selectedModel ?: 'Select a provider first' }}</span>
                            <x-icon name="chevron-down" class="size-4 shrink-0 text-muted transition-transform duration-200 group-aria-expanded:rotate-180" />
                        </button>
                        <div id="model-panel" hidden class="absolute top-full right-0 left-0 z-20 mt-2 origin-top animate-scale-in overflow-hidden rounded-xl border border-line bg-paper shadow-pop">
                            <p id="model-query" class="border-b border-line/60 px-5 py-2 font-mono text-xs text-muted" hidden></p>
                            <ul id="model-list" role="listbox" aria-labelledby="model-label" tabindex="-1" class="max-h-72 overflow-y-auto py-2"></ul>
                        </div>
                        <p id="models-status" role="status" class="text-xs text-muted">Models are loaded from your provider. Open the list and start typing to filter.</p>
                        @error('model')<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="api_key" class="flex items-center gap-2 text-sm font-medium">API key <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="relative">
                            <input id="api_key" name="api_key" type="password" value="{{ $retainedKey ?? ($setting ? $keyMask : '') }}" autocomplete="off" maxlength="500" @required(! $setting) aria-invalid="{{ $errors->has('api_key') ? 'true' : 'false' }}" aria-describedby="api_key-hint" class="field min-h-12 pr-12">
                            <button type="button" data-password-toggle aria-label="Show API key" aria-pressed="false" class="group absolute inset-y-0 right-1 my-auto flex size-10 items-center justify-center rounded-lg text-muted transition hover:text-ink">
                                <x-icon name="eye" class="size-[18px] group-aria-pressed:hidden" />
                                <x-icon name="eye-off" class="hidden size-[18px] group-aria-pressed:block" />
                            </button>
                        </div>
                        <p id="api_key-hint" class="text-xs text-muted">{{ $setting ? 'Your key is saved and encrypted. Click the field to replace it.' : 'Paste the key from your provider dashboard.' }}</p>
                        @error('api_key')<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="flex flex-col gap-6 border-t border-line pt-6">
                    <div class="flex flex-wrap items-center gap-3">
                        @php $connected = session('connection_status'); @endphp
                        <x-button type="submit" variant="secondary" :formaction="route('settings.ai.test')" :leading="$connected ? 'check-circle' : 'zap'">Test connection</x-button>
                        @if ($connected)
                            <p role="status" class="inline-flex animate-fade-in items-center gap-1.5 rounded-full bg-success-bg px-3 py-1.5 text-sm font-medium text-success-fg"><x-icon name="check-circle" class="size-4" />{{ $connected }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <a href="{{ route('settings.ai.edit') }}" class="inline-flex min-h-11 items-center text-sm text-muted underline underline-offset-4 transition hover:text-ink">Cancel</a>
                        <x-primary-button>Save settings</x-primary-button>
                    </div>
                </div>
            </form>
        @else
            @if ($orderedProviders->isNotEmpty())
                <ol class="stagger flex flex-col gap-3">
                    @foreach ($orderedProviders as $item)
                        @php $isDefault = ! $item->exists; @endphp
                        <li class="card {{ $isDefault ? 'border-dashed' : 'card-hover' }} flex animate-fade-up flex-wrap items-center justify-between gap-4 p-5">
                            <div class="flex min-w-0 items-center gap-4">
                                <x-avatar :name="$providers[$item->provider]['label'] ?? $item->provider" size="lg" class="rounded-2xl" />
                                <div class="flex min-w-0 flex-col gap-1.5">
                                    <p class="text-sm font-medium wrap-anywhere">{{ $providers[$item->provider]['label'] ?? $item->provider }} · {{ $item->model }}</p>
                                    <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                                        @if ($isDefault)
                                            @if ($loop->first)
                                                <x-badge tone="brand">Default</x-badge>
                                            @else
                                                <x-badge tone="neutral">Fallback {{ $loop->index }}</x-badge>
                                                <x-badge tone="neutral">Default</x-badge>
                                            @endif
                                            <span class="inline-flex items-center gap-1"><x-icon name="shield-check" class="size-3.5" />Managed on server</span>
                                        @else
                                            <x-badge :tone="$loop->first ? 'brand' : 'neutral'">{{ $loop->first ? 'Used first' : 'Fallback '.$loop->index }}</x-badge>
                                            <span class="inline-flex items-center gap-1"><x-icon name="key" class="size-3.5" />API key {{ $canManage ? $keyMask : 'saved' }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                            @if ($canManage)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($orderedProviders->count() > 1)
                                        @php
                                            $reorderAction = $isDefault
                                                ? route('settings.ai.reorder-default')
                                                : route('settings.ai.reorder', $item);
                                        @endphp
                                        <form action="{{ $reorderAction }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="direction" value="up">
                                            <x-button type="submit" variant="ghost" size="sm" :disabled="$loop->first" aria-label="Move {{ $providers[$item->provider]['label'] ?? $item->provider }} up">↑</x-button>
                                        </form>
                                        <form action="{{ $reorderAction }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="direction" value="down">
                                            <x-button type="submit" variant="ghost" size="sm" :disabled="$loop->last" aria-label="Move {{ $providers[$item->provider]['label'] ?? $item->provider }} down">↓</x-button>
                                        </form>
                                    @endif
                                    @if (! $isDefault)
                                        <x-button variant="secondary" size="sm" :href="route('settings.ai.edit', ['edit' => $item->id])" leading="pencil">Edit</x-button>
                                        <form action="{{ route('settings.ai.destroy', $item) }}" method="POST" data-confirm-title="Remove this AI provider?" data-confirm-message="Requests will no longer use {{ $providers[$item->provider]['label'] ?? $item->provider }} · {{ $item->model }}. You can add it again later." data-confirm-accept="Remove provider">
                                            @csrf
                                            @method('DELETE')
                                            <x-button type="submit" variant="danger-ghost" size="sm" leading="trash">Remove</x-button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @else
                <x-empty-state icon="sparkles" title="No AI provider yet">No AI provider is configured yet.</x-empty-state>
            @endif

            @if ($canManage)
                <div><x-button :href="route('settings.ai.edit', ['add' => 1])" leading="plus">{{ $orderedProviders->isNotEmpty() ? 'Add another provider' : 'Set up AI provider' }}</x-button></div>
            @else
                <p class="text-sm text-muted">Only admins and HR can change these settings.</p>
            @endif
        @endif
    </section>
    @if ($showForm)
        <script>
            (() => {
                const hasStoredKey = @js($setting !== null);
                const keyMask = @js($keyMask);
                const providers = @js(collect($providers)->map(fn ($provider) => ['requiresKey' => $provider['models_require_key'], 'fallback' => $provider['fallback_models']]));
                const provider = document.getElementById('provider');
                const apiKey = document.getElementById('api_key');
                const field = document.getElementById('model');
                const button = document.getElementById('model-button');
                const valueLabel = document.getElementById('model-value');
                const panel = document.getElementById('model-panel');
                const queryLabel = document.getElementById('model-query');
                const list = document.getElementById('model-list');
                const status = document.getElementById('models-status');
                let models = [];
                let placeholder = 'Select a provider first';
                let visible = [];
                let active = -1;
                let query = '';
                let latest = 0;
                let timer;
                let controller = null;
                const form = provider.closest('form');

                const typedKey = () => (apiKey.value === keyMask ? '' : apiKey.value);

                const isOpen = () => ! panel.hidden;

                const showValue = () => { valueLabel.textContent = field.value || placeholder; };

                const renderList = () => {
                    const needle = query.toLowerCase();
                    visible = models.filter((id) => id.toLowerCase().includes(needle));
                    active = Math.max(0, visible.indexOf(field.value));
                    queryLabel.hidden = query === '';
                    queryLabel.textContent = query;

                    if (visible.length === 0) {
                        list.replaceChildren(Object.assign(document.createElement('li'), { className: 'px-5 py-3 text-sm text-muted', textContent: models.length ? 'No models match' : placeholder }));
                        button.removeAttribute('aria-activedescendant');
                        return;
                    }

                    list.replaceChildren(...visible.map((id, index) => {
                        const item = document.createElement('li');
                        item.id = 'model-option-' + index;
                        item.setAttribute('role', 'option');
                        item.setAttribute('aria-selected', String(id === field.value));
                        item.className = 'cursor-pointer px-5 py-2.5 text-sm break-all transition-colors';
                        item.textContent = id;
                        item.addEventListener('mousedown', (event) => { event.preventDefault(); choose(id); });
                        return item;
                    }));
                    highlight();
                };

                const highlight = () => {
                    [...list.children].forEach((item, index) => {
                        const on = index === active;
                        item.classList.toggle('bg-fill', on);
                        item.classList.toggle('font-medium', item.getAttribute('aria-selected') === 'true');
                        if (on) {
                            button.setAttribute('aria-activedescendant', item.id);
                            item.scrollIntoView({ block: 'nearest' });
                        }
                    });
                };

                const open = () => {
                    if (button.disabled) { return; }
                    query = '';
                    panel.hidden = false;
                    button.setAttribute('aria-expanded', 'true');
                    renderList();
                };

                const close = () => {
                    panel.hidden = true;
                    button.setAttribute('aria-expanded', 'false');
                    button.removeAttribute('aria-activedescendant');
                    query = '';
                };

                const choose = (id) => {
                    field.value = id;
                    showValue();
                    close();
                    button.focus();
                };

                button.addEventListener('click', () => (isOpen() ? close() : open()));
                button.addEventListener('blur', close);
                panel.addEventListener('mousedown', (event) => event.preventDefault());

                button.addEventListener('keydown', (event) => {
                    if (event.ctrlKey || event.metaKey || event.altKey) { return; }

                    if (event.key === 'Escape' && isOpen()) { event.preventDefault(); close(); return; }
                    if (event.key === 'Tab') { return; }

                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        if (! isOpen()) { open(); return; }
                        if (visible.length) { active = (active + (event.key === 'ArrowDown' ? 1 : -1) + visible.length) % visible.length; highlight(); }
                        return;
                    }
                    if (event.key === 'Enter' || (event.key === ' ' && query === '')) {
                        event.preventDefault();
                        if (! isOpen()) { open(); } else if (visible[active]) { choose(visible[active]); }
                        return;
                    }
                    if (event.key === 'Backspace' && isOpen()) { event.preventDefault(); query = query.slice(0, -1); renderList(); return; }

                    if (event.key.length === 1) {
                        event.preventDefault();
                        if (! isOpen()) { open(); }
                        query += event.key;
                        renderList();
                    }
                });

                const setModels = (next, emptyText) => {
                    models = next;
                    placeholder = emptyText;
                    if (field.value && ! models.includes(field.value) && models.length) { models = [field.value, ...models]; }
                    if (! field.value || ! models.includes(field.value)) { field.value = ''; }
                    showValue();
                    if (isOpen()) { renderList(); }
                };

                const load = async () => {
                    const request = ++latest;

                    if (! provider.value) {
                        setModels([], 'Select a provider first');
                        status.textContent = 'Models are loaded from your provider.';
                        return;
                    }

                    const config = providers[provider.value];
                    if (config.requiresKey && ! typedKey() && ! hasStoredKey) {
                        setModels(config.fallback, 'Enter your API key to load models');
                        status.textContent = 'Showing common models. Enter your API key to load the full list from your provider.';
                        return;
                    }

                    status.textContent = 'Loading models…';
                    button.disabled = true;
                    controller?.abort();
                    controller = new AbortController();
                    try {
                        const response = await fetch(@js(route('settings.ai.models')), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                            body: JSON.stringify({ provider: provider.value, api_key: typedKey(), setting: @js($setting?->id) }),
                            signal: controller.signal,
                        });
                        const data = await response.json();
                        if (request !== latest) { return; }
                        if (! response.ok) {
                            throw new Error(data.message ?? data.errors?.api_key?.[0] ?? 'Could not load models.');
                        }
                        setModels(data.models, 'No models available');
                        status.textContent = data.models.length + ' models available from your provider. Open the list and start typing to filter.';
                    } catch (error) {
                        if (error?.name === 'AbortError') { return; }
                        if (request === latest) { setModels([], 'Models could not be loaded'); status.textContent = error.message; }
                    } finally {
                        if (request === latest) { button.disabled = false; }
                    }
                };

                provider.addEventListener('change', () => { field.value = ''; load(); });
                apiKey.addEventListener('focus', () => { if (apiKey.value === keyMask) { apiKey.value = ''; } });
                apiKey.addEventListener('blur', () => { if (apiKey.value === '' && hasStoredKey) { apiKey.value = keyMask; clearTimeout(timer); load(); } });
                apiKey.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 700); });
                form?.addEventListener('submit', () => { clearTimeout(timer); controller?.abort(); });

                if (field.value) { models = [field.value]; }
                load();
            })();
        </script>
    @endif
</x-dashboard-layout>
