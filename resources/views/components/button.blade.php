@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button', 'icon' => null, 'leading' => null])

@php
    $variants = [
        'primary' => 'bg-brand text-white shadow-btn not-disabled:hover:bg-brand/90 [--spinner:#fff]',
        'secondary' => 'border border-line bg-paper text-ink not-disabled:hover:border-subtle/60 not-disabled:hover:bg-fill',
        'soft' => 'bg-brand-soft text-brand-fg not-disabled:hover:bg-brand-soft/60',
        'ghost' => 'text-muted not-disabled:hover:bg-fill not-disabled:hover:text-ink',
        'danger' => 'bg-danger text-white shadow-btn not-disabled:hover:bg-danger/90 [--spinner:#fff]',
        'danger-ghost' => 'text-danger-fg not-disabled:hover:bg-danger-bg',
    ];

    $sizes = [
        'sm' => 'min-h-9 gap-1.5 px-3.5 text-[13px]',
        'md' => 'min-h-11 gap-2 px-5 text-sm',
        'lg' => 'min-h-12 gap-2 px-6 text-sm',
    ];

    $iconMotion = match ($icon) {
        'arrow-right' => 'group-hover/btn:translate-x-0.5',
        'arrow-up-right' => 'group-hover/btn:translate-x-0.5 group-hover/btn:-translate-y-0.5',
        default => '',
    };

    $classes = ['group/btn relative inline-flex items-center justify-center rounded-xl font-medium whitespace-nowrap transition duration-200 ease-out select-none active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50', $variants[$variant] ?? $variants['primary'], $sizes[$size] ?? $sizes['md']];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($leading)<x-icon :name="$leading" class="btn-icon size-4" />@endif
        <span class="btn-label">{{ $slot }}</span>
        @if ($icon)<x-icon :name="$icon" class="btn-icon size-4 transition-transform duration-200 {{ $iconMotion }}" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($leading)<x-icon :name="$leading" class="btn-icon size-4" />@endif
        <span class="btn-label">{{ $slot }}</span>
        @if ($icon)<x-icon :name="$icon" class="btn-icon size-4 transition-transform duration-200 {{ $iconMotion }}" />@endif
    </button>
@endif
