@props(['status'])

@php
    $tone = match ($status) {
        'shortlisted', 'hired' => 'success',
        'interview' => 'warning',
        'rejected', 'failed' => 'danger',
        'parsing', 'analyzing' => 'info',
        'scored' => 'brand',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone" dot :pulse="in_array($status, \App\Models\Application::IN_PROGRESS_STATUSES, true)" {{ $attributes->class('capitalize') }}>{{ $status }}</x-badge>
