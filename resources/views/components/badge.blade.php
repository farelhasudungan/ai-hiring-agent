@props(['tone' => 'neutral', 'dot' => false, 'pulse' => false])

@php
    $tones = [
        'neutral' => 'bg-fill text-muted',
        'brand' => 'bg-brand-soft text-brand-fg',
        'success' => 'bg-success-bg text-success-fg',
        'warning' => 'bg-warning-bg text-warning-fg',
        'danger' => 'bg-danger-bg text-danger-fg',
        'info' => 'bg-info-bg text-info-fg',
        'outline' => 'border border-line text-muted',
    ];

    $dots = [
        'neutral' => 'bg-subtle text-subtle',
        'brand' => 'bg-brand text-brand',
        'success' => 'bg-success text-success',
        'warning' => 'bg-warning text-warning',
        'danger' => 'bg-danger text-danger',
        'info' => 'bg-info text-info',
        'outline' => 'bg-subtle text-subtle',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap', $tones[$tone] ?? $tones['neutral']]) }}>
    @if ($dot)
        <span @class(['size-1.5 rounded-full', $dots[$tone] ?? $dots['neutral'], 'animate-pulse-dot' => $pulse]) aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
