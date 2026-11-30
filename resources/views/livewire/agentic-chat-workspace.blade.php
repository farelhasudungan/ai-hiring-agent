@php
    $meta = [
        'model' => $log?->model_used,
        'provider' => $log?->provider,
        'prompt_tokens' => $log?->prompt_tokens,
        'completion_tokens' => $log?->completion_tokens,
        'total_tokens' => $log?->total_tokens,
    ];
@endphp

<div
    class="page-width px-4 py-8 sm:px-6 md:px-8"
    data-agentic-chat
    data-stream-url="{{ route('agentic-chat.stream') }}"
    data-stream-timeout="{{ (int) config('agentic-chat.stream_timeout_ms', 120000) }}"
    data-session-id="{{ $session?->id }}"
>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Agentic Chat</p>
            <h1 class="mt-2 font-serif text-3xl tracking-[-0.015em] sm:text-4xl">Ruang kerja rekrutmen</h1>
        </div>
        <p class="max-w-sm text-sm leading-6 text-body">
            Asisten HR Roku membantu membaca CV, menyusun pertanyaan wawancara, dan merangkum kandidat.
            Rekomendasi AI bersifat <em>advisory</em> — keputusan tetap di tangan rekruter.
        </p>
    </div>

    <div class="grid gap-4 lg:grid-cols-[280px_minmax(0,1fr)] lg:items-start xl:grid-cols-[280px_minmax(0,1fr)_minmax(0,22rem)]">
        <livewire:chat-session-sidebar :active-session-id="$session?->id" />

        <section
            class="flex min-h-[60vh] min-w-0 flex-col overflow-hidden rounded-card border border-hairline bg-elevated lg:h-[calc(100dvh-17rem)]"
            data-chat-panel
            aria-busy="{{ $isProcessing ? 'true' : 'false' }}"
        >
            <header class="flex flex-wrap items-start justify-between gap-3 border-b border-hairline px-4 py-4 sm:px-6">
                <div class="min-w-0">
                    <h2 class="truncate font-serif text-2xl tracking-[-0.009em]">
                        {{ $session?->title ?: 'Obrolan baru' }}
                    </h2>
                    <p class="mt-1 text-xs text-muted">
                        System prompt rekrutmen Roku disuntikkan di sisi server.
                    </p>
                </div>

                <dl class="flex flex-wrap items-center gap-1.5" data-chat-meta aria-label="Metadata respons terakhir">
                    <div class="mini-tag">Model <span class="font-[450] text-ink" data-meta-model>{{ $meta['model'] ?? '—' }}</span></div>
                    <div class="mini-tag">Provider <span class="font-[450] text-ink" data-meta-provider>{{ $meta['provider'] ?? '—' }}</span></div>
                    <div class="mini-tag">Prompt <span class="font-[450] text-ink" data-meta-prompt-tokens>{{ $meta['prompt_tokens'] ?? '—' }}</span></div>
                    <div class="mini-tag">Completion <span class="font-[450] text-ink" data-meta-completion-tokens>{{ $meta['completion_tokens'] ?? '—' }}</span></div>
                    <div class="mini-tag">Total <span class="font-[450] text-ink" data-meta-total-tokens>{{ $meta['total_tokens'] ?? '—' }}</span></div>
                </dl>
            </header>

            <div
                class="flex-1 space-y-4 overflow-y-auto px-4 py-5 sm:px-6"
                data-chat-messages
                aria-live="polite"
                aria-relevant="additions text"
            >
                @if($messages->isEmpty())
                    <div class="mx-auto flex h-full max-w-md flex-col items-center justify-center gap-4 py-10 text-center">
                        <span class="icon-bubble">
                            <x-roku-icon name="sparkles" :size="20" />
                        </span>
                        <h3 class="font-serif text-2xl tracking-[-0.009em]">Mulai obrolan baru</h3>
                        <p class="text-sm leading-6 text-body">
                            Tanyakan apa pun seputar rekrutmen: membaca CV, menyusun pertanyaan wawancara,
                            atau membandingkan kandidat.
                        </p>
                        <div class="rounded-2xl bg-blush-peach px-4 py-3 text-left text-sm leading-6 text-sienna-brown">
                            Contoh: “Buat 3 pertanyaan wawancara teknis untuk Senior Backend Engineer.”
                        </div>
                    </div>
                @else
                    @foreach($messages as $message)
                        <div class="flex {{ $message['role'] === 'user' ? 'justify-end' : 'justify-start' }}" wire:key="message-{{ $message['id'] }}">
                            <div @class([
                                'max-w-[85%] rounded-card px-4 py-3 text-sm leading-relaxed break-words whitespace-pre-line',
                                'bg-ink text-canvas' => $message['role'] === 'user',
                                'bg-surface text-ink' => $message['role'] !== 'user',
                            ])>
                                @if($message['role'] !== 'user')
                                    <p class="mb-1 flex flex-wrap items-center gap-1.5 text-[10px] tracking-[0.12em] text-muted uppercase">
                                        Asisten Roku
                                        @foreach($message['languages'] as $language)
                                            <span class="rounded-full border border-hairline px-1.5 py-0.5 text-[9px] tracking-normal normal-case">{{ $language }}</span>
                                        @endforeach
                                    </p>
                                @endif
                                {{ $message['text'] }}
                                @if($message['languages'] !== [])
                                    <p class="mt-2 text-xs text-muted">Kode selengkapnya ada di panel Code Visualizer.</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>

            <form class="border-t border-hairline px-4 py-4 sm:px-6" wire:submit="sendPrompt" data-chat-form novalidate>
                <label for="chat-prompt" class="sr-only">Prompt untuk asisten rekrutmen</label>
                <textarea
                    id="chat-prompt"
                    name="prompt"
                    rows="1"
                    maxlength="1000"
                    wire:model="prompt"
                    data-chat-input
                    @disabled($isProcessing)
                    class="auth-input resize-none disabled:opacity-60"
                    placeholder="Tanyakan sesuatu tentang kandidat, CV, atau proses rekrutmen…"
                ></textarea>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-muted">
                        Enter untuk kirim · Shift+Enter untuk baris baru ·
                        <span data-chat-counter>{{ mb_strlen($prompt) }}</span>/1000
                    </p>
                    <button
                        type="submit"
                        class="button-primary shrink-0 disabled:cursor-not-allowed disabled:opacity-60"
                        data-chat-send
                        wire:target="sendPrompt"
                        @disabled($isProcessing)
                        wire:loading.attr="disabled"
                    >
                        <span wire:loading.remove wire:target="sendPrompt" data-chat-send-label>
                            {{ $isProcessing ? 'AI sedang berpikir…' : 'Kirim' }}
                        </span>
                        <span wire:loading wire:target="sendPrompt">Mengirim…</span>
                        <x-roku-icon name="arrow-up" :size="18" wire:loading.remove wire:target="sendPrompt" />
                    </button>
                </div>

                @error('prompt')
                    <p class="mt-2 text-sm text-ink" role="alert" data-chat-validation-error>{{ $message }}</p>
                @enderror

                @if($isProcessing)
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <p class="inline-flex items-center gap-2 rounded-full bg-surface px-3 py-1.5 text-xs text-body" role="status" data-chat-processing>
                            <span class="size-2 animate-pulse rounded-full bg-ink" aria-hidden="true"></span>
                            Menunggu jawaban dari penyedia LLM…
                        </p>
                        {{-- Escape hatch when the browser transport stalls or dies. --}}
                        <button
                            type="button"
                            wire:click="cancelProcessing"
                            wire:loading.attr="disabled"
                            wire:target="cancelProcessing"
                            class="inline-flex min-h-9 items-center rounded-full border border-hairline px-3 text-xs text-body transition-colors hover:bg-surface hover:text-ink"
                            data-chat-cancel
                        >
                            Batalkan
                        </button>
                    </div>
                @endif

                <p class="sr-only" data-chat-status aria-live="polite"></p>

                @if($errorMessage)
                    <div class="mt-3 flex items-start justify-between gap-3 rounded-2xl border border-hairline bg-fog px-4 py-3" data-chat-error role="alert">
                        <p class="text-sm leading-6 text-ink" data-chat-error-message>{{ $errorMessage }}</p>
                        <button type="button" wire:click="retryPrompt" wire:loading.attr="disabled" wire:target="retryPrompt" class="text-link shrink-0" data-chat-retry>Ulangi</button>
                    </div>
                @endif
            </form>
        </section>

        <aside
            class="flex min-h-[40vh] min-w-0 flex-col overflow-hidden rounded-card border border-hairline bg-fog lg:col-span-2 lg:max-h-[60vh] xl:col-span-1 xl:h-[calc(100dvh-17rem)] xl:max-h-none"
            data-code-panel
            aria-label="Visualisasi kode"
        >
            <header class="border-b border-hairline px-4 py-4">
                <p class="eyebrow">Code visualizer</p>
                <h2 class="mt-1 font-serif text-xl tracking-[-0.009em]">Potongan kode</h2>
                <p class="mt-1 text-xs leading-5 text-muted">Kode dari jawaban asisten ditampilkan tanpa dieksekusi.</p>
            </header>

            <div class="flex-1 overflow-y-auto px-3 py-3">
                @forelse($codeBlocks as $block)
                    @php
                        $blockKey = 'code-'.$block['message_id'].'-'.$loop->index;
                        $lineCount = substr_count($block['code'], "\n") + 1;
                    @endphp
                    <article class="mb-3 overflow-hidden rounded-2xl border border-hairline bg-elevated" wire:key="{{ $blockKey }}" data-code-block>
                        <header class="flex items-center justify-between gap-2 border-b border-hairline px-3 py-2">
                            <span class="mini-tag">{{ $block['label'] }}</span>
                            <button
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-full px-2 text-xs text-body transition-colors hover:bg-surface hover:text-ink"
                                data-code-copy
                                aria-label="Salin kode {{ $block['label'] }}"
                            >
                                <x-roku-icon name="copy" :size="14" />
                                <span data-code-copy-label>Salin</span>
                            </button>
                        </header>
                        <div class="flex overflow-x-auto text-xs leading-5">
                            <span aria-hidden="true" class="shrink-0 border-r border-hairline bg-fog px-2 py-3 text-right font-mono whitespace-pre text-muted select-none">{{ implode("\n", range(1, $lineCount)) }}</span>
                            <pre class="min-w-0 flex-1 px-3 py-3 font-mono"><code id="{{ $blockKey }}" class="language-{{ $block['language'] }}" data-code-highlight>{{ $block['code'] }}</code></pre>
                        </div>
                    </article>
                @empty
                    <div class="flex h-full flex-col items-center justify-center gap-3 px-4 py-10 text-center">
                        <span class="icon-bubble">
                            <x-roku-icon name="layers" :size="20" />
                        </span>
                        <p class="text-sm leading-6 text-body">
                            Belum ada blok kode pada obrolan ini. Minta contoh kode PHP, JavaScript, atau SQL
                            untuk melihat panel ini bekerja.
                        </p>
                    </div>
                @endforelse
            </div>
        </aside>
    </div>

    <template data-chat-user-template>
        <div class="flex justify-end" data-chat-optimistic>
            <div class="max-w-[85%] rounded-card bg-ink px-4 py-3 text-sm leading-relaxed break-words whitespace-pre-line text-canvas" data-chat-user-text></div>
        </div>
    </template>

    <template data-chat-assistant-template>
        <div class="flex justify-start" data-chat-optimistic>
            <div class="max-w-[85%] rounded-card bg-surface px-4 py-3 text-sm leading-relaxed break-words whitespace-pre-line text-ink">
                <p class="mb-1 text-[10px] tracking-[0.12em] text-muted uppercase">Asisten Roku</p>
                <span data-chat-stream-text></span>
                <span class="inline-flex items-center gap-1 align-middle" data-chat-typing aria-hidden="true">
                    <span class="size-1.5 animate-bounce rounded-full bg-muted"></span>
                    <span class="size-1.5 animate-bounce rounded-full bg-muted [animation-delay:150ms]"></span>
                    <span class="size-1.5 animate-bounce rounded-full bg-muted [animation-delay:300ms]"></span>
                </span>
            </div>
        </div>
    </template>
</div>
