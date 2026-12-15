<x-dashboard-layout :title="$conversation->title" flush>
    <x-chat-tabs :conversations="$conversations" :current="$conversation">
        <section class="flex min-h-0 min-w-0 flex-1 flex-col" aria-label="Conversation"
            data-chat
            data-chat-url="{{ route('chat.messages.store', $conversation) }}"
            data-chat-token="{{ csrf_token() }}"
            @if ($firstMessage) data-chat-first-message="{{ $firstMessage }}" @endif>
            <div class="flex items-center justify-between gap-3 border-b border-line/70 bg-paper px-4 py-2">
                <div class="min-w-0">
                    <h1 class="truncate text-sm font-medium">{{ $conversation->title }}</h1>
                    <p class="flex items-center gap-1.5 truncate text-xs text-muted"><x-icon name="briefcase" class="size-3.5 shrink-0" />Searching in: {{ $conversation->job?->title ?? 'all job postings' }}</p>
                </div>
                <button type="button" data-chat-delete="{{ route('chat.destroy', $conversation) }}" data-chat-delete-title="{{ $conversation->title }}" class="inline-flex shrink-0 items-center gap-2 rounded-full border border-line px-4 py-2 text-sm text-muted transition duration-200 hover:border-danger hover:bg-danger-bg hover:text-danger-fg"><x-icon name="trash" class="size-4" />Delete</button>
            </div>

            <div data-chat-scroll class="flex-1 overflow-y-auto scroll-smooth">
                <div data-chat-messages class="mx-auto flex w-full max-w-3xl flex-col gap-8 px-4 py-8" aria-live="polite"></div>
            </div>

            <div class="border-t border-line/50 bg-canvas px-4 pt-3 pb-4">
                <form data-chat-form class="mx-auto flex w-full max-w-3xl flex-col gap-2">
                    @unless ($hasAiProvider)
                        <p role="alert" class="flex items-start gap-2 rounded-xl border border-warning-line bg-warning-bg px-4 py-3 text-sm text-warning-fg"><x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" /><span>Set up an AI provider in <a href="{{ route('settings.ai.edit') }}" class="font-medium underline">AI settings</a> before using the chat.</span></p>
                    @endunless
                    <x-chat-composer :max-length="$maxLength" :disabled="! $hasAiProvider" :ai-settings="$aiSettings" :selected-ai-setting-id="$selectedAiSettingId" placeholder="Ask a follow-up or refine the search…" />
                </form>
            </div>
        </section>

        <script type="application/json" id="chat-history">@json($messages, JSON_HEX_TAG | JSON_HEX_AMP)</script>
    </x-chat-tabs>
</x-dashboard-layout>
