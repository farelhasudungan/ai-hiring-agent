@props(['score', 'size' => 96, 'stroke' => 8, 'label' => true])

@php
    $value = max(0, min(100, (float) $score));
    $radius = ($size - $stroke) / 2;
    $length = round(2 * M_PI * $radius, 2);
    $offset = round($length * (1 - $value / 100), 2);
    $tone = $value >= 75 ? 'success' : ($value >= 50 ? 'warning' : 'danger');
@endphp

<div {{ $attributes->class('relative inline-flex shrink-0 items-center justify-center') }} style="width: {{ $size }}px; height: {{ $size }}px" role="img" aria-label="Match score {{ $score }} out of 100">
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 {{ $size }} {{ $size }}" class="-rotate-90" aria-hidden="true">
        <circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $radius }}" fill="none" stroke="var(--color-line)" stroke-width="{{ $stroke }}" />
        <circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $radius }}" fill="none" stroke="var(--color-{{ $tone }})" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-dasharray="{{ $length }}" stroke-dashoffset="{{ $offset }}" class="animate-ring-fill" style="--ring-length: {{ $length }}; --ring-offset: {{ $offset }}" />
    </svg>
    @if ($label)
        <span class="absolute inset-0 flex flex-col items-center justify-center leading-none">
            <span class="text-2xl font-semibold tracking-tight tabular-nums">{{ $score }}</span>
            <span class="mt-1 text-[10px] text-muted">/ 100</span>
        </span>
    @endif
</div>
