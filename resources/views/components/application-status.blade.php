@props(['status', 'screening' => null])

@php
    $tone = match ($status) {
        'shortlisted', 'hired' => 'success',
        'interview' => 'warning',
        'rejected', 'failed' => 'danger',
        'parsing', 'analyzing' => 'info',
        'scored' => 'brand',
        default => 'neutral',
    };

    $stageLabel = null;

    if ($status === 'analyzing' && is_array($screening?->pipeline_trace)) {
        $runningStage = collect($screening->pipeline_trace)->firstWhere('status', 'running');
        $stageLabel = match ($runningStage['key'] ?? null) {
            'resume_parser' => 'Parsing',
            'candidate_scoring' => 'Evaluating',
            'hiring_recommendation' => 'Synthesizing',
            default => null,
        };
    }

    $label = $stageLabel !== null
        ? 'Analyzing · '.$stageLabel
        : ucfirst($status);
@endphp

<x-badge :tone="$tone" dot :pulse="in_array($status, \App\Models\Application::IN_PROGRESS_STATUSES, true)" {{ $attributes }}>{{ $label }}</x-badge>
