@props(['status'])

@php
    $style = match ($status) {
        'shortlisted', 'hired' => 'bg-green-50 font-medium text-green-800',
        'interview' => 'bg-amber-50 font-medium text-amber-800',
        'rejected' => 'bg-red-50 font-medium text-red-800',
        default => 'bg-canvas',
    };
@endphp

<span {{ $attributes->class(['rounded-full px-3 py-1.5 text-xs capitalize', $style]) }}>{{ $status }}</span>
