<aside class="flex min-w-0 flex-col rounded-card border border-hairline bg-fog p-3 lg:max-h-[max(36rem,calc(100dvh-12.5rem))]" data-chat-sidebar aria-label="Riwayat obrolan">
    <button type="button" wire:click="newChat" wire:loading.attr="disabled" class="button-primary min-h-11 w-full shrink-0 py-2.5 text-sm" data-chat-new>
        <x-roku-icon name="sparkles" :size="18" />
        Obrolan baru
    </button>

    <nav
        class="mt-3 flex gap-2 overflow-x-auto pb-1 lg:min-h-0 lg:flex-1 lg:flex-col lg:gap-1 lg:overflow-y-auto lg:overflow-x-hidden lg:pb-0"
        aria-label="Daftar obrolan"
    >
        @forelse($sessions as $item)
            <button
                type="button"
                wire:click="selectSession({{ $item->id }})"
                wire:key="session-{{ $item->id }}"
                data-chat-session
                @class([
                    'flex shrink-0 flex-col gap-1 rounded-2xl border px-3 py-2.5 text-left transition-colors lg:w-full lg:shrink',
                    'border-transparent hover:border-hairline hover:bg-surface',
                    'border-hairline bg-surface' => $activeSessionId === $item->id,
                ])
                @if($activeSessionId === $item->id) aria-current="true" @endif
            >
                <span class="max-w-[13rem] truncate text-sm font-[450] lg:max-w-none">
                    {{ $item->title ?: 'Obrolan tanpa judul' }}
                </span>
                <span class="text-xs whitespace-nowrap text-muted">
                    {{ $item->updated_at?->diffForHumans() }} · {{ $item->messages_count }} pesan
                </span>
            </button>
        @empty
            <p class="px-3 py-4 text-sm leading-6 text-muted">
                Belum ada obrolan. Mulai dengan pertanyaan pertama Anda.
            </p>
        @endforelse
    </nav>
</aside>
