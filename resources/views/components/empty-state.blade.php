@props(['icon' => 'inbox', 'title' => null])

<div {{ $attributes->class('flex flex-col items-center gap-4 rounded-2xl border border-dashed border-line px-6 py-12 text-center') }}>
    <span class="flex size-12 animate-float items-center justify-center rounded-2xl bg-fill text-muted">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <div class="flex max-w-sm flex-col gap-1.5">
        @if ($title)
            <p class="text-sm font-medium">{{ $title }}</p>
        @endif
        <p class="text-sm text-muted">{{ $slot }}</p>
    </div>
    @isset($action)
        {{ $action }}
    @endisset
</div>
