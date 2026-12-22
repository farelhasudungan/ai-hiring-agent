@php
    $name = $application->full_name ?? $application->documents->first()?->origin_name ?? $application->documents->first()?->file_name ?? 'Candidate #'.$application->id;
    $result = $screening?->parsed_response ?? [];
    $canScreen = in_array($application->status, \App\Models\Application::SELECTABLE_STATUSES, true)
        && $application->documents->contains(fn ($document) => $document->parsing_status === 'success' && $document->parsed_text !== null);
    $recommendationTones = [
        'strong_match' => 'success',
        'shortlist' => 'success',
        'review' => 'warning',
        'reject' => 'danger',
    ];
@endphp

<x-dashboard-layout :title="$name">
    <div class="flex flex-col gap-8" data-live-candidates @if (in_array($application->status, \App\Models\Application::IN_PROGRESS_STATUSES, true)) data-poll @endif>
        <x-page-header :title="$name" :back="route('job-postings.show', $jobPosting)" :backLabel="$jobPosting->title">
            <x-slot:meta>
                <div class="flex flex-wrap items-center gap-3" data-live="candidate-meta">
                    <x-application-status :status="$application->status" :screening="$screening" />
                    @if ($screening?->recommendation)
                        <x-badge :tone="$recommendationTones[$screening->recommendation] ?? 'neutral'" class="capitalize">{{ str_replace('_', ' ', $screening->recommendation) }}</x-badge>
                    @endif
                </div>
            </x-slot:meta>
            @can('update', $jobPosting)
                @if ($canScreen)
                    <x-slot:actions>
                        <form action="{{ route('job-postings.screening.store', $jobPosting) }}" method="POST">
                            @csrf
                            <input type="hidden" name="application_ids[]" value="{{ $application->id }}">
                            <x-button type="submit" icon="sparkles">{{ match ($application->status) { 'failed' => 'Retry AI screening', 'scored' => 'Run AI screening again', default => 'Run AI screening' } }}</x-button>
                        </form>
                    </x-slot:actions>
                @endif
            @endcan
        </x-page-header>

        @if (session('status'))
            <p role="status" class="flex items-start gap-2 rounded-xl border border-success-line bg-success-bg px-5 py-4 text-sm text-success-fg"><x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />{{ session('status') }}</p>
        @endif
        @error('screening')<p role="alert" class="flex items-start gap-2 rounded-xl border border-danger-line bg-danger-bg px-5 py-4 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4 shrink-0" />{{ $message }}</p>@enderror

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <div class="flex min-w-0 flex-col gap-6" data-live="candidate-screening">
                @if ($application->status === 'analyzing' || $screening?->status === 'running')
                    <section class="card flex flex-col gap-3 p-6 sm:p-8" aria-labelledby="screening-live-heading">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 id="screening-live-heading" class="inline-flex items-center gap-2 text-base font-medium text-ink">
                                <span class="size-2 animate-pulse-dot rounded-full bg-brand" aria-hidden="true"></span>
                                Analyzing candidate…
                            </h2>
                            <span class="text-xs text-muted">Updating live</span>
                        </div>
                        @if ($screening?->status === 'failed')
                            <p role="status" class="text-sm text-muted">The last attempt did not work ({{ $screening->error_message ?? 'unknown error' }}). It will be tried again automatically.</p>
                        @else
                            <p role="status" class="text-sm text-muted">AI screening is running.</p>
                        @endif
                        <x-pipeline-trace :screening="$screening" :application="$application" :open="true" :trace-id="'detail-trace-'.$application->id" />
                    </section>
                @elseif ($screening === null)
                    <x-empty-state icon="sparkles" title="Not screened yet">This candidate has not been screened by AI yet.</x-empty-state>
                @elseif ($screening->status === 'success')
                    <section class="card flex flex-col gap-6 p-6 sm:p-8" aria-labelledby="screening-heading">
                        <div class="flex flex-col gap-2">
                            <div class="flex flex-wrap items-center justify-between gap-4">
                                <h2 id="screening-heading" class="inline-flex items-center gap-2 text-lg font-medium"><x-icon name="sparkles" class="size-5 text-brand-fg" />AI screening</h2>
                                <p class="text-xs text-muted">{{ $screening->model_name }}@if ($screening->completed_at) · <x-local-time :value="$screening->completed_at" />@endif</p>
                            </div>
                            <x-pipeline-trace :screening="$screening" :application="$application" :open="false" :trace-id="'detail-trace-'.$application->id" />
                        </div>

                        <div class="flex flex-wrap items-center gap-6">
                            <x-score-ring :score="$screening->match_score" :size="112" :stroke="9" />
                            <div class="flex min-w-0 flex-1 flex-col gap-2">
                                <h3 class="text-sm font-medium">Summary</h3>
                                <p class="text-sm leading-relaxed whitespace-pre-line text-muted">{{ $result['summary'] ?? '' }}</p>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="flex flex-col gap-3 rounded-xl bg-success-bg/60 p-5">
                                <h3 class="inline-flex items-center gap-2 text-sm font-medium text-success-fg"><x-icon name="check-circle" class="size-4" />Strengths</h3>
                                <ul class="flex list-disc flex-col gap-1.5 pl-5 text-sm text-muted">@forelse ($result['strengths'] ?? [] as $item)<li>{{ $item }}</li>@empty<li class="list-none">None listed.</li>@endforelse</ul>
                            </div>
                            <div class="flex flex-col gap-3 rounded-xl bg-warning-bg/60 p-5">
                                <h3 class="inline-flex items-center gap-2 text-sm font-medium text-warning-fg"><x-icon name="alert-triangle" class="size-4" />Gaps</h3>
                                <ul class="flex list-disc flex-col gap-1.5 pl-5 text-sm text-muted">@forelse ($result['gaps'] ?? [] as $item)<li>{{ $item }}</li>@empty<li class="list-none">None listed.</li>@endforelse</ul>
                            </div>
                        </div>

                        @foreach (['matched_skills' => ['Matched skills', 'bg-success-bg text-success-fg'], 'missing_skills' => ['Missing skills', 'bg-warning-bg text-warning-fg'], 'risk_flags' => ['Risk flags', 'bg-danger-bg text-danger-fg']] as $key => [$label, $style])
                            @if (! empty($screening->{$key}))
                                <div class="flex flex-col gap-2">
                                    <h3 class="text-sm font-medium">{{ $label }}</h3>
                                    <ul class="flex flex-wrap gap-2">@foreach ($screening->{$key} as $item)<li class="rounded-full px-3 py-1.5 text-xs font-medium {{ $style }}">{{ $item }}</li>@endforeach</ul>
                                </div>
                            @endif
                        @endforeach

                        <p class="flex items-start gap-2 rounded-xl bg-fill px-4 py-3 text-xs text-muted"><x-icon name="info" class="mt-0.5 size-4 shrink-0" />AI output is a recommendation only. The hiring decision stays with you.</p>
                    </section>
                @else
                    <div class="flex flex-col gap-4">
                        <p role="alert" class="flex items-start gap-3 rounded-2xl border border-danger-line bg-danger-bg p-6 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-5 shrink-0" />The last AI screening failed: {{ $screening->error_message ?? 'unknown error' }}</p>
                        <x-pipeline-trace :screening="$screening" :application="$application" :open="true" :trace-id="'detail-trace-'.$application->id" />
                    </div>
                @endif

                @if ($screening?->summaryMarkdown())
                    <details class="group card p-6">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium">Raw AI output (Markdown)<x-icon name="chevron-down" class="size-4 text-muted transition-transform duration-200 group-open:rotate-180" /></summary>
                        <pre class="mt-4 overflow-x-auto text-xs leading-relaxed whitespace-pre-wrap wrap-anywhere text-muted">{{ $screening->summaryMarkdown() }}</pre>
                    </details>
                @endif
            </div>

            <div class="flex min-w-0 flex-col gap-6 xl:sticky xl:top-24">
                <section class="card flex flex-col gap-5 p-6" aria-labelledby="contact-heading">
                    <div class="flex items-center gap-4">
                        <x-avatar :name="$name" size="lg" />
                        <h2 id="contact-heading" class="text-lg font-medium">Candidate</h2>
                    </div>
                    <dl class="flex flex-col gap-4">
                        <div class="flex items-start gap-3"><x-icon name="mail" class="mt-0.5 size-4 shrink-0 text-subtle" /><div class="min-w-0"><dt class="text-xs text-muted">Email</dt><dd class="text-sm font-medium wrap-anywhere">{{ $application->email ?? 'Not extracted yet' }}</dd></div></div>
                        <div class="flex items-start gap-3"><x-icon name="phone" class="mt-0.5 size-4 shrink-0 text-subtle" /><div><dt class="text-xs text-muted">Phone</dt><dd class="text-sm font-medium">{{ $application->phone ?? 'Not extracted yet' }}</dd></div></div>
                        <div class="flex items-start gap-3"><x-icon name="calendar" class="mt-0.5 size-4 shrink-0 text-subtle" /><div><dt class="text-xs text-muted">Submitted</dt><dd class="text-sm font-medium"><x-local-time :value="$application->submitted_at" /></dd></div></div>
                    </dl>
                    @if ($application->documents->isNotEmpty())
                        <ul class="flex flex-col gap-2 border-t border-line pt-4">
                            @foreach ($application->documents as $document)
                                <li>
                                    @php $badgeText = str_replace('_', ' ', $document->type).' · '.($document->origin_name ?? $document->file_name).' · '.$document->parsing_status; @endphp
                                    @if ($document->file_path)
                                        <a href="{{ route('job-postings.candidates.documents.show', [$jobPosting, $application, $document]) }}" target="_blank" rel="noopener" class="group flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-xs wrap-anywhere transition hover:border-subtle/60 hover:bg-fill" @if ($document->error_message) title="{{ $document->error_message }}" @endif><x-icon name="file-text" class="size-4 shrink-0 text-muted" /><span class="min-w-0 flex-1">{{ $badgeText }}</span><x-icon name="external-link" class="size-3.5 shrink-0 text-subtle transition group-hover:text-ink" /></a>
                                    @else
                                        <span class="flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-xs wrap-anywhere" @if ($document->error_message) title="{{ $document->error_message }}" @endif><x-icon name="file-text" class="size-4 shrink-0 text-muted" /><span class="min-w-0 flex-1">{{ $badgeText }}</span></span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @foreach ($application->documents->where('parsing_status', 'failed')->whereNotNull('error_message') as $document)
                            <p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg wrap-anywhere"><x-icon name="alert-circle" class="mt-0.5 size-4 shrink-0" />{{ $document->origin_name ?? $document->file_name }}: {{ $document->error_message }}</p>
                        @endforeach
                    @endif
                </section>

                @can('update', $jobPosting)
                    @php
                        $canDecide = in_array($application->status, \App\Models\Application::DECIDABLE_STATUSES, true);
                        $currentDecision = old('decision', $application->status);
                        $decisionStyles = [
                            'shortlisted' => ['user-check', 'has-checked:border-success has-checked:bg-success-bg has-checked:text-success-fg'],
                            'interview' => ['calendar', 'has-checked:border-warning has-checked:bg-warning-bg has-checked:text-warning-fg'],
                            'hired' => ['check-circle', 'has-checked:border-success has-checked:bg-success-bg has-checked:text-success-fg'],
                            'rejected' => ['x-circle', 'has-checked:border-danger has-checked:bg-danger-bg has-checked:text-danger-fg'],
                        ];
                    @endphp
                    <section class="card flex flex-col gap-5 p-6" aria-labelledby="decision-heading">
                        <div class="flex flex-col gap-1">
                            <h2 id="decision-heading" class="text-lg font-medium">Recruiter decision</h2>
                            @if ($application->reviewed_at)
                                <p class="text-xs text-muted">Decided by {{ $application->reviewer?->name ?? 'a former user' }} · <x-local-time :value="$application->reviewed_at" /></p>
                            @endif
                        </div>

                        @unless ($canDecide)
                            <p class="flex items-start gap-2 rounded-xl bg-fill px-4 py-3 text-sm text-muted"><x-icon name="info" class="mt-0.5 size-4 shrink-0" />You can record a decision once parsing or AI screening finishes.</p>
                        @endunless

                        <form action="{{ route('job-postings.candidates.decision', [$jobPosting, $application]) }}" method="POST" class="flex flex-col gap-5">
                            @csrf
                            @method('PATCH')
                            <fieldset @disabled(! $canDecide) class="flex flex-col gap-3">
                                <legend class="mb-3 text-sm font-medium">Decision</legend>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach (\App\Models\Application::DECISIONS as $value => $label)
                                        <label class="flex min-h-12 cursor-pointer items-center gap-2 rounded-xl border border-line px-4 text-sm font-medium transition duration-200 hover:border-subtle/60 hover:bg-fill has-disabled:cursor-not-allowed has-disabled:opacity-50 has-[:focus-visible]:outline-2 {{ $decisionStyles[$value][1] }}">
                                            <input type="radio" name="decision" value="{{ $value }}" @checked($currentDecision === $value) required class="sr-only">
                                            <x-icon :name="$decisionStyles[$value][0]" class="size-4 shrink-0" />
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('decision')<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@enderror
                            </fieldset>

                            <div class="flex flex-col gap-2">
                                <label for="decision-notes" class="flex items-center gap-2 text-sm font-medium">Notes <span class="text-xs font-normal text-muted">Optional</span></label>
                                <textarea id="decision-notes" name="notes" rows="3" maxlength="2000" @disabled(! $canDecide) aria-invalid="{{ $errors->has('notes') ? 'true' : 'false' }}" class="field disabled:opacity-50">{{ old('notes', $application->notes) }}</textarea>
                                @error('notes')<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@enderror
                            </div>

                            <x-button type="submit" icon="check" :disabled="! $canDecide">Save decision</x-button>
                        </form>
                    </section>
                @endcan
            </div>
        </div>
    </div>
</x-dashboard-layout>
