@props(['maxLength', 'disabled' => false, 'placeholder' => 'Describe the candidate you are looking for…', 'aiSettings' => [], 'selectedAiSettingId' => null])

<div class="flex flex-col gap-2">
    <div class="flex items-end gap-2 rounded-3xl border border-line bg-paper p-2 shadow-sm focus-within:border-zinc-400">
        <label for="chat-message" class="sr-only">Your message</label>
        <textarea id="chat-message" name="message" rows="1" maxlength="{{ $maxLength }}" required data-chat-input @disabled($disabled) placeholder="{{ $placeholder }}"
            class="max-h-48 min-h-11 flex-1 resize-none bg-transparent px-4 py-2.5 text-base outline-none placeholder:text-zinc-400 disabled:cursor-not-allowed">{{ $slot }}</textarea>
        <button type="submit" data-chat-submit @disabled($disabled) aria-label="Send message"
            class="flex size-11 shrink-0 items-center justify-center rounded-full bg-ink text-paper transition hover:bg-zinc-700 disabled:cursor-not-allowed disabled:bg-zinc-300">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
    </div>
    @if (count($aiSettings) > 0)
        <div class="flex flex-wrap items-center justify-center gap-2">
            <label for="chat-ai-setting" class="text-xs text-muted">Model</label>
            <select id="chat-ai-setting" name="ai_setting_id" data-chat-model class="min-h-9 max-w-full rounded-full border border-line bg-paper px-3 text-xs">
                @foreach ($aiSettings as $option)
                    <option value="{{ $option['id'] }}" @selected($selectedAiSettingId !== null && (int) $selectedAiSettingId === $option['id'])>{{ $option['label'] }}</option>
                @endforeach
            </select>
            @if (count($aiSettings) > 1)
                <span class="text-xs text-zinc-400">Your other providers are used if it fails.</span>
            @endif
        </div>
    @endif
    <p class="text-center text-xs text-zinc-400">Enter to send, Shift+Enter for a new line. AI answers are based on your stored resumes; always review candidates yourself.</p>
</div>
