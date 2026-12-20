@props(['conversations', 'current' => null])

<div class="flex min-h-0 flex-1 flex-col" data-chat-tabs>
    <div class="flex items-center justify-between gap-3 border-b border-line/70 bg-paper px-4">
        <div role="tablist" aria-label="Candidate chat" class="flex gap-1">
            @foreach (['chat' => 'Chat', 'history' => 'History'] as $key => $label)
                <button type="button" role="tab" id="chat-tab-{{ $key }}" data-chat-tab="{{ $key }}" aria-controls="chat-panel-{{ $key }}" aria-selected="{{ $key === 'chat' ? 'true' : 'false' }}" tabindex="{{ $key === 'chat' ? '0' : '-1' }}"
                    class="relative inline-flex min-h-12 items-center gap-2 px-4 text-sm font-medium text-muted transition hover:text-ink aria-selected:text-ink aria-selected:after:absolute aria-selected:after:inset-x-3 aria-selected:after:bottom-0 aria-selected:after:h-0.5 aria-selected:after:rounded-full aria-selected:after:bg-brand"><x-icon :name="$key === 'chat' ? 'message-square' : 'clock'" class="size-4" />{{ $label }}@if ($key === 'history') <span class="rounded-full bg-fill px-2 py-0.5 text-xs font-normal">{{ $conversations->count() }}</span>@endif</button>
            @endforeach
        </div>
        <a href="{{ route('chat.index') }}" class="group inline-flex min-h-9 shrink-0 items-center gap-2 rounded-full border border-line px-4 whitespace-nowrap text-sm font-medium transition duration-200 hover:border-subtle/60 hover:bg-fill">
            <x-icon name="plus" class="size-4 transition-transform duration-300 group-hover:rotate-90" />
            New search
        </a>
    </div>

    <div role="tabpanel" id="chat-panel-chat" aria-labelledby="chat-tab-chat" class="flex min-h-0 flex-1 flex-col">
        {{ $slot }}
    </div>

    <div role="tabpanel" id="chat-panel-history" aria-labelledby="chat-tab-history" hidden class="min-h-0 flex-1 overflow-y-auto">
        <nav class="stagger mx-auto flex w-full max-w-3xl flex-col gap-2 px-4 py-8" aria-label="Search history">
            @forelse ($conversations as $item)
                <div @class(['card-hover flex items-center gap-2 rounded-2xl border bg-paper pr-2', 'border-brand' => $current?->is($item), 'border-line' => ! $current?->is($item)])>
                    <a href="{{ route('chat.show', $item) }}" @if ($current?->is($item)) aria-current="page" @endif class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-2 p-4">
                        <span class="min-w-0 truncate text-sm font-medium">{{ $item->title }}</span>
                        <time datetime="{{ $item->updated_at->copy()->utc()->toIso8601String() }}" data-local-title class="text-xs text-muted">{{ $item->updated_at->diffForHumans() }}</time>
                    </a>
                    <button type="button" data-chat-delete="{{ route('chat.destroy', $item) }}" data-chat-delete-title="{{ $item->title }}" aria-label="Delete search {{ $item->title }}" class="flex size-10 shrink-0 items-center justify-center rounded-full text-muted transition hover:bg-danger-bg hover:text-danger-fg">
                        <x-icon name="trash" class="size-4" />
                    </button>
                </div>
            @empty
                <x-empty-state icon="search" title="No searches yet">No searches yet.</x-empty-state>
            @endforelse
        </nav>
    </div>
</div>

<dialog id="chat-delete-dialog" aria-labelledby="chat-delete-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
    <form method="POST" data-chat-delete-form class="flex flex-col gap-5 p-6 sm:p-8">
        @csrf
        @method('DELETE')
        <div class="flex items-start gap-4">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-danger-bg text-danger-fg"><x-icon name="alert-triangle" class="size-5" /></span>
            <div class="flex flex-col gap-2">
                <h2 id="chat-delete-heading" class="text-lg font-medium">Delete this search?</h2>
                <p class="text-sm text-muted wrap-anywhere"><span data-chat-delete-name class="font-medium text-ink"></span> and all its messages will be removed. This cannot be undone.</p>
            </div>
        </div>
        <div class="flex flex-wrap justify-end gap-3">
            <x-button type="button" variant="secondary" data-chat-delete-cancel>Cancel</x-button>
            <x-button type="submit" variant="danger">Delete</x-button>
        </div>
    </form>
</dialog>
