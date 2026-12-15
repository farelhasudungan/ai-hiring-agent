@props(['title', 'eyebrow' => null, 'back' => null, 'backLabel' => 'Back', 'id' => null])

<div {{ $attributes->class('flex flex-wrap items-end justify-between gap-6') }}>
    <div class="flex min-w-0 flex-col gap-3">
        @if ($back)
            <a href="{{ $back }}" class="group inline-flex w-fit items-center gap-1.5 text-sm text-muted transition hover:text-ink">
                <x-icon name="arrow-left" class="size-4 transition-transform duration-200 group-hover:-translate-x-0.5" />
                {{ $backLabel }}
            </a>
        @endif
        @if ($eyebrow)
            <p class="eyebrow">{{ $eyebrow }}</p>
        @endif
        <h1 @if ($id) id="{{ $id }}" @endif class="text-3xl leading-tight font-medium tracking-tight wrap-anywhere sm:text-4xl">{{ $title }}</h1>
        @isset($meta)
            {{ $meta }}
        @endisset
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
    @endisset
</div>
