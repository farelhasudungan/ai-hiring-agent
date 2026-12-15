@props(['maxLength', 'disabled' => false, 'placeholder' => 'Describe the candidate you are looking for…', 'aiSettings' => [], 'selectedAiSettingId' => null])

<div class="flex flex-col gap-2">
    <div class="flex items-end gap-2 rounded-3xl border border-line bg-paper p-2 shadow-card transition duration-200 focus-within:border-brand focus-within:shadow-[0_0_0_4px_color-mix(in_oklab,var(--color-brand)_14%,transparent)]">
        <label for="chat-message" class="sr-only">Your message</label>
        <textarea id="chat-message" name="message" rows="1" maxlength="{{ $maxLength }}" required data-chat-input @disabled($disabled) placeholder="{{ $placeholder }}"
            class="max-h-48 min-h-11 flex-1 resize-none bg-transparent px-4 py-2.5 text-base outline-none placeholder:text-subtle disabled:cursor-not-allowed">{{ $slot }}</textarea>
        <span data-chat-counter data-max="{{ $maxLength }}" hidden class="self-center pr-1 text-xs text-muted tabular-nums" aria-hidden="true"></span>
        <button type="submit" data-chat-submit @disabled($disabled) aria-label="Send message"
            class="group flex size-11 shrink-0 items-center justify-center rounded-full bg-brand text-white shadow-btn transition duration-200 hover:bg-brand/90 active:scale-95 disabled:cursor-not-allowed disabled:bg-fill disabled:text-subtle disabled:shadow-none">
            <x-icon name="arrow-up" class="size-5 transition-transform duration-200 group-hover:-translate-y-0.5" />
        </button>
    </div>
    @if (count($aiSettings) > 0)
        <div class="flex flex-wrap items-center justify-center gap-2">
            <label for="chat-ai-setting" class="inline-flex items-center gap-1.5 text-xs text-muted"><x-icon name="sparkles" class="size-3.5" />Model</label>
            <select id="chat-ai-setting" name="ai_setting_id" data-chat-model class="min-h-9 max-w-full rounded-full border border-line bg-paper px-3 text-xs transition hover:border-subtle/60">
                @foreach ($aiSettings as $option)
                    <option value="{{ $option['id'] }}" @selected((int) $selectedAiSettingId === $option['id'])>{{ $option['label'] }}</option>
                @endforeach
            </select>
            @if (count($aiSettings) > 1)
                <span class="text-xs text-subtle">Others are used if it fails.</span>
            @endif
        </div>
    @endif
    <p class="text-center text-xs text-subtle">Enter to send, Shift+Enter for a new line. AI answers are based on your stored resumes; always review candidates yourself.</p>
</div>
