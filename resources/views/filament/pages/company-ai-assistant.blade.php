<x-filament-panels::page>
    @php
        $metrics = $this->metrics;
        $sessions = $this->sessions;
        $messages = $this->chatMessages;
        $companyJobs = $this->companyJobs;
    @endphp

    <div class="roku-ai-shell">
        {{-- Live Company Database Context Strip --}}
        <div class="roku-ai-context-bar">
            <div class="roku-ai-context-meta">
                <span class="roku-ai-context-stat">{{ $metrics['open_jobs'] }}/{{ $metrics['total_jobs'] }} lowongan aktif</span>
                <span class="roku-ai-context-sep" aria-hidden="true">·</span>
                <span class="roku-ai-context-stat">{{ $metrics['total_applications'] }} lamaran masuk</span>
                <span class="roku-ai-context-sep" aria-hidden="true">·</span>
                <span class="roku-ai-context-stat">{{ $metrics['scored_applications'] }} dinilai AI</span>
            </div>

            <div class="roku-ai-context-filter">
                <label for="ai-job-filter" class="roku-ai-filter-label">Fokus lowongan</label>
                <div class="fi-input-wrp roku-ai-select-wrp">
                    <select id="ai-job-filter" wire:model.live="selectedJobId" class="fi-select-input">
                        <option value="">Semua lowongan perusahaan</option>
                        @foreach ($companyJobs as $job)
                            <option value="{{ $job->id }}">{{ $job->title }} ({{ ucfirst($job->status) }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- Main Workspace Grid --}}
        <div class="roku-ai-grid">
            {{-- Sessions Sidebar --}}
            <aside class="roku-ai-sidebar" aria-label="Riwayat obrolan asisten AI">
                <button type="button" wire:click="newChat" class="fi-btn fi-color-primary roku-ai-new-btn">
                    + Obrolan baru
                </button>

                <div class="roku-ai-session-list">
                    @forelse ($sessions as $session)
                        <button
                            type="button"
                            wire:key="ai-session-{{ $session->id }}"
                            wire:click="selectSession({{ $session->id }})"
                            class="roku-ai-session-item {{ $sessionId === $session->id ? 'is-active' : '' }}"
                        >
                            <span class="roku-ai-session-title">{{ $session->title }}</span>
                            <span class="roku-ai-session-time">{{ $session->updated_at?->diffForHumans() }}</span>
                        </button>
                    @empty
                        <p class="roku-ai-empty-sessions">Belum ada riwayat obrolan. Mulai pertanyaan pertama Anda di sebelah kanan.</p>
                    @endforelse
                </div>
            </aside>

            {{-- Conversation Panel --}}
            <section class="roku-ai-chat-card" aria-label="Percakapan Asisten AI Rekrutmen">
                <div
                    class="roku-ai-messages"
                    x-data
                    x-init="$el.scrollTop = $el.scrollHeight"
                    x-on:livewire:navigated.window="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
                    x-effect="$wire.sessionId; $nextTick(() => { $el.scrollTop = $el.scrollHeight })"
                >
                    @if ($messages === [])
                        <div class="roku-ai-welcome">
                            <p class="roku-ai-eyebrow">ASISTEN REKRUTMEN BERBASIS DATABASE</p>
                            <h2 class="roku-ai-welcome-title">Tanyakan apa saja tentang pelamar Anda.</h2>
                            <p class="roku-ai-welcome-desc">
                                Asisten ini membaca data lowongan, jumlah lamaran, hasil ekstraksi CV, jawaban formulir, dan skor kriteria perusahaan {{ $metrics['company_name'] }} secara langsung.
                            </p>

                            <div class="roku-ai-suggestions">
                                @foreach ($this->suggestedPrompts as $suggestion)
                                    <button
                                        type="button"
                                        wire:click="useSuggestion({{ \Illuminate\Support\Js::from($suggestion) }})"
                                        wire:loading.attr="disabled"
                                        class="roku-ai-suggestion-chip"
                                    >
                                        <span>{{ $suggestion }}</span>
                                        <span aria-hidden="true">→</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @else
                        @foreach ($messages as $message)
                            <div wire:key="ai-msg-{{ $message['id'] }}" class="roku-ai-msg-row {{ $message['role'] === 'user' ? 'is-user' : 'is-assistant' }}">
                                <div class="roku-ai-bubble {{ $message['role'] === 'user' ? 'is-user' : 'is-assistant' }}">
                                    <div class="roku-ai-bubble-meta">
                                        <span>{{ $message['role'] === 'user' ? 'Anda' : 'Asisten AI Roku' }}</span>
                                        @if ($message['created_at'] !== '')
                                            <span>{{ $message['created_at'] }}</span>
                                        @endif
                                    </div>

                                    @if ($message['role'] === 'user')
                                        <div class="roku-ai-user-text">{{ $message['text'] }}</div>
                                    @else
                                        <div class="roku-ai-markdown">{{ $message['html'] }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    @endif

                    <div wire:loading wire:target="sendMessage,useSuggestion" class="roku-ai-msg-row is-assistant">
                        <div class="roku-ai-bubble is-assistant roku-ai-loading-bubble" role="status">
                            <span class="roku-ai-dot is-pulsing" aria-hidden="true"></span>
                            <span>AI sedang membaca database perusahaan dan CV pelamar…</span>
                        </div>
                    </div>
                </div>

                @if ($errorMessage)
                    <div class="roku-ai-error" role="alert">
                        {{ $errorMessage }}
                    </div>
                @endif

                <form wire:submit="sendMessage" class="roku-ai-composer">
                    <label for="company-ai-prompt" class="sr-only">Pertanyaan untuk Asisten AI Rekrutmen</label>
                    <div class="fi-input-wrp roku-ai-textarea-wrp">
                        <textarea
                            id="company-ai-prompt"
                            wire:model="prompt"
                            rows="2"
                            maxlength="1500"
                            placeholder="Contoh: Berapa lamaran yang masuk? Atau tanyakan isi CV, pengalaman, dan keahlian pelamar tertentu…"
                            class="fi-input roku-ai-textarea"
                            x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.sendMessage(); }"
                            wire:loading.attr="disabled"
                            wire:target="sendMessage,useSuggestion"
                        ></textarea>
                    </div>
                    @error('prompt')
                        <p class="roku-ai-field-error" role="alert">{{ $message }}</p>
                    @enderror

                    <div class="roku-ai-composer-footer">
                        <p class="roku-ai-hint">
                            Enter untuk kirim · Shift+Enter untuk baris baru · Jawaban bersifat advisory, keputusan akhir tetap di HR.
                            @if ($lastModelUsed)
                                · Model: {{ $lastModelUsed }}
                            @endif
                        </p>
                        <button
                            type="submit"
                            class="fi-btn fi-color-primary roku-ai-send-btn"
                            wire:loading.attr="disabled"
                            wire:target="sendMessage,useSuggestion"
                        >
                            <span wire:loading.remove wire:target="sendMessage,useSuggestion">Kirim →</span>
                            <span wire:loading wire:target="sendMessage,useSuggestion">Memproses…</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</x-filament-panels::page>
