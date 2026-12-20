@props(['screening' => null, 'application' => null, 'open' => false, 'traceId' => 'pipeline-trace'])

@php
    $isAnalyzing = $application !== null && $application->status === 'analyzing';
    $steps = is_array($screening?->pipeline_trace) && $screening->pipeline_trace !== []
        ? $screening->pipeline_trace
        : ($isAnalyzing ? [
            [
                'key' => 'resume_parser',
                'agent' => 'ResumeParserAgent',
                'tool' => 'parse_documents',
                'label' => 'Extract and consolidate resume documents',
                'status' => 'running',
                'duration_ms' => null,
                'summary' => 'Reading parsed candidate documents…',
            ],
            [
                'key' => 'candidate_scoring',
                'agent' => 'CandidateScoringAgent',
                'tool' => 'evaluate_rubric',
                'label' => 'Evaluate match against job requirements',
                'status' => 'pending',
                'duration_ms' => null,
                'summary' => 'Waiting for document extraction',
            ],
            [
                'key' => 'hiring_recommendation',
                'agent' => 'HiringRecommendationAgent',
                'tool' => 'synthesize_recommendation',
                'label' => 'Synthesize score, skill gaps, and recommendation',
                'status' => 'pending',
                'duration_ms' => null,
                'summary' => 'Waiting for rubric evaluation',
            ],
        ] : []);

    $runningStep = collect($steps)->firstWhere('status', 'running');
    $failedStep = collect($steps)->firstWhere('status', 'failed');
    $totalMs = (int) ($screening?->duration_ms ?? 0);

    if ($totalMs <= 0) {
        $totalMs = collect($steps)->sum(fn (array $step): int => (int) ($step['duration_ms'] ?? 0));
    }

    $seconds = max(1, (int) round($totalMs / 1000));
    $durationText = $seconds >= 60 ? round($seconds / 60).'m' : $seconds.'s';

    $summarizeReasoning = static function (string $text): string {
        $cleaned = trim((string) preg_replace('/\s+/', ' ', str_replace('**', '', (string) preg_replace('/^\s*#{1,6}\s+/m', '', $text))));
        $stripped = $cleaned;

        for ($pass = 0; $pass < 3; $pass++) {
            $next = trim((string) preg_replace('/^(okay|ok|alright|well|hmm+|so|wait|let\'?s see|let me see|let me think)[,.\s:;!-]+/i', '', $stripped));

            if ($next === $stripped || $next === '') {
                break;
            }

            $stripped = $next;
        }

        preg_match_all('/[^.!?]+[.!?]?/', $stripped, $matches);
        $sentences = array_values(array_filter(array_map('trim', $matches[0] ?? [])));
        $title = $sentences[0] ?? $stripped;

        if (mb_strlen($title) < 20 && isset($sentences[1])) {
            $title .= ' '.$sentences[1];
        }

        $title = trim(rtrim($title, '.!?'));

        if (mb_strlen($title) > 88) {
            $title = trim((string) preg_replace('/\s+\S*$/', '', mb_substr($title, 0, 88))).'…';
        }

        if ($title === '') {
            return 'AI reasoning';
        }

        return mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1);
    };
@endphp

@if ($steps !== [])
    <details
        data-trace-id="{{ $traceId }}"
        @if ($open || $runningStep !== null) open @endif
        class="group/trace"
    >
        <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 text-xs text-muted transition hover:text-ink select-none">
            @if ($runningStep !== null)
                <span class="size-1.5 shrink-0 animate-pulse-dot rounded-full bg-brand" aria-hidden="true"></span>
                <span>Working…</span>
            @elseif ($failedStep !== null)
                <x-icon name="alert-circle" class="size-3.5 shrink-0 text-danger-fg" />
                <span class="text-danger-fg">Failed after {{ $durationText }}</span>
            @else
                <span>Worked for {{ $durationText }}</span>
            @endif
            <x-icon name="chevron-down" class="size-3.5 shrink-0 text-muted transition-transform duration-200 group-open/trace:rotate-180" />
        </summary>

        <div class="mt-2 flex flex-col gap-2">
            @foreach ($steps as $index => $step)
                @php
                    $stepStatus = $step['status'] ?? 'pending';
                    $line = $step['summary'] ?? $step['label'] ?? 'Completed step';
                    $toolName = $step['tool'] ?? $step['agent'] ?? null;
                @endphp
                <div class="flex items-start gap-2 text-xs {{ $stepStatus === 'pending' ? 'text-subtle' : 'text-muted' }}">
                    @if ($stepStatus === 'running')
                        <span class="mt-1 flex size-3.5 shrink-0 items-center justify-center" aria-hidden="true">
                            <span class="size-1.5 animate-pulse-dot rounded-full bg-brand"></span>
                        </span>
                    @elseif ($stepStatus === 'failed')
                        <x-icon name="alert-circle" class="mt-0.5 size-3.5 shrink-0 text-danger-fg" />
                    @elseif ($stepStatus === 'pending')
                        <span class="mt-1 flex size-3.5 shrink-0 items-center justify-center" aria-hidden="true">
                            <span class="size-1.5 rounded-full bg-line"></span>
                        </span>
                    @else
                        <x-icon name="bot" class="mt-0.5 size-3.5 shrink-0 text-muted/80" />
                    @endif

                    <span class="min-w-0 leading-snug wrap-anywhere">
                        @if ($toolName)
                            <code class="rounded bg-fill px-1.5 py-0.5 font-mono text-[11px] {{ $stepStatus === 'pending' ? 'text-subtle' : 'text-ink' }}">{{ $toolName }}</code>
                            <span> · {{ $line }}</span>
                        @else
                            {{ $line }}
                        @endif
                    </span>
                </div>

                @if (! empty($step['reasoning']) && is_string($step['reasoning']))
                    <details
                        data-trace-id="{{ $traceId }}-thought-{{ $index }}"
                        class="group/thought"
                    >
                        <summary class="inline-flex max-w-full cursor-pointer list-none items-start gap-2 text-xs text-muted transition hover:text-ink select-none">
                            <x-icon name="sparkles" class="mt-0.5 size-3.5 shrink-0 text-muted/80" />
                            <span class="min-w-0 leading-snug wrap-anywhere">{{ $summarizeReasoning($step['reasoning']) }}</span>
                            <x-icon name="chevron-down" class="mt-0.5 size-3.5 shrink-0 text-muted/70 transition-transform duration-200 group-open/thought:rotate-180" />
                        </summary>
                        <p class="mt-1.5 ml-2 border-l-2 border-line pl-3 text-xs leading-relaxed text-muted whitespace-pre-wrap wrap-anywhere">{{ trim($step['reasoning']) }}</p>
                    </details>
                @endif
            @endforeach
        </div>
    </details>
@endif
