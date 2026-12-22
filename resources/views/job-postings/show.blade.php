@php
    $statusTones = ['draft' => 'neutral', 'open' => 'success', 'closed' => 'outline'];
    $scoreTone = fn (?int $score): string => $score === null ? 'neutral' : ($score >= 75 ? 'success' : ($score >= 50 ? 'warning' : 'danger'));
@endphp

<x-dashboard-layout :title="$jobPosting->title">
    <div class="flex flex-col gap-8">
        <x-page-header :title="$jobPosting->title" :back="route('job-postings.index')" backLabel="All job postings">
            <x-slot:meta>
                <div class="flex flex-wrap items-center gap-3">
                    <p class="inline-flex items-center gap-1.5 text-sm text-muted"><x-icon name="map-pin" class="size-4" />{{ collect([$jobPosting->department, $jobPosting->location])->filter()->join(' · ') ?: 'No department or location' }}</p>
                    <x-badge :tone="$statusTones[$jobPosting->status] ?? 'neutral'" :dot="$jobPosting->status === 'open'" class="capitalize">{{ $jobPosting->status }}</x-badge>
                </div>
            </x-slot:meta>
            @can('update', $jobPosting)
                <x-slot:actions>
                    <x-button variant="secondary" :href="route('job-postings.edit', $jobPosting)" leading="pencil">Edit job posting</x-button>
                    <x-button type="button" data-open-dialog="upload-candidates" aria-haspopup="dialog" leading="upload">Upload candidates</x-button>
                </x-slot:actions>
            @endcan
        </x-page-header>

        <section class="stagger grid grid-cols-3 gap-2 sm:gap-4" aria-label="Job posting summary">
            <div class="card flex animate-fade-up flex-col items-start gap-2 p-3 sm:flex-row sm:items-center sm:gap-4 sm:p-5">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand-fg sm:size-11"><x-icon name="users" class="size-5" /></span>
                <div><p class="text-xs text-muted">Applications</p><p class="text-2xl font-medium tracking-tight tabular-nums">{{ $jobPosting->applications_count }}</p></div>
            </div>
            <div class="card flex animate-fade-up flex-col items-start gap-2 p-3 sm:flex-row sm:items-center sm:gap-4 sm:p-5">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-warning-bg text-warning-fg sm:size-11"><x-icon name="layers" class="size-5" /></span>
                <div><p class="text-xs text-muted">Required skills</p><p class="text-2xl font-medium tracking-tight tabular-nums">{{ count($jobPosting->required_skills) }}</p></div>
            </div>
            <div class="card flex animate-fade-up flex-col items-start gap-2 p-3 sm:flex-row sm:items-center sm:gap-4 sm:p-5">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-info-bg text-info-fg sm:size-11"><x-icon name="clock" class="size-5" /></span>
                <div><p class="text-xs text-muted">Minimum experience</p><p class="text-sm font-medium">{{ $jobPosting->min_experience_years !== null ? $jobPosting->min_experience_years . ' years' : 'Not specified' }}</p></div>
            </div>
        </section>

        <section class="card flex flex-col gap-6 p-6 sm:p-8" aria-label="Job details">
            <div class="flex flex-col gap-2"><h2 class="text-sm font-medium">Description</h2><p class="text-sm leading-relaxed whitespace-pre-line text-muted">{{ $jobPosting->description }}</p></div>

            @if ($jobPosting->requirements)
                <div class="flex flex-col gap-2"><h2 class="text-sm font-medium">Requirements</h2><p class="text-sm leading-relaxed whitespace-pre-line text-muted">{{ $jobPosting->requirements }}</p></div>
            @endif

            <div class="flex flex-col gap-2">
                <h2 class="text-sm font-medium">Required skills</h2>
                <ul class="flex flex-wrap gap-2">@foreach ($jobPosting->required_skills as $skill)<li class="rounded-full bg-brand-soft px-3 py-1.5 text-xs font-medium text-brand-fg">{{ $skill }}</li>@endforeach</ul>
            </div>

            @if (! empty($jobPosting->nice_to_have))
                <div class="flex flex-col gap-2">
                    <h2 class="text-sm font-medium">Nice to have</h2>
                    <ul class="flex flex-wrap gap-2">@foreach ($jobPosting->nice_to_have as $skill)<li class="rounded-full border border-line px-3 py-1.5 text-xs text-muted">{{ $skill }}</li>@endforeach</ul>
                </div>
            @endif
        </section>

        <section class="card flex flex-col gap-5 p-6 sm:p-8" aria-labelledby="candidates-heading" data-live-candidates @if ($hasCandidatesInProgress) data-poll @endif>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h2 id="candidates-heading" class="text-lg font-medium">Candidates</h2>
                <p class="inline-flex items-center gap-2 text-xs text-muted" data-live="candidate-count">
                    @if ($hasCandidatesInProgress)<span class="size-1.5 animate-pulse-dot rounded-full bg-info text-info" aria-hidden="true"></span>@endif
                    {{ $screenableCount }} waiting for AI screening
                </p>
            </div>

            @error('screening')<p role="alert" class="flex items-start gap-2 rounded-xl border border-danger-line bg-danger-bg px-5 py-4 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4 shrink-0" />{{ $message }}</p>@enderror

            <div class="flex flex-col gap-4" data-live="candidate-list">
                @if ($applications->isEmpty())
                    <x-empty-state icon="file-text" title="No candidates yet">No candidates yet. Upload PDFs to get started.</x-empty-state>
                @else
                    <form action="{{ route('job-postings.screening.store', $jobPosting) }}" method="POST" class="flex flex-col gap-4" data-selection-form>
                        @csrf
                        @can('update', $jobPosting)
                            <div class="flex items-center gap-4 border-b border-line px-3 pb-3 text-xs text-muted">
                                <input type="checkbox" data-select-all id="select-all-candidates" aria-label="Select all candidates that can be screened" class="size-5 rounded border-line accent-brand">
                                <label for="select-all-candidates" class="cursor-pointer select-none">Select all</label>
                                <span data-selection-count class="ml-auto" aria-live="polite"></span>
                            </div>
                        @endcan
                        <ul class="flex flex-col divide-y divide-line/60">
                            @foreach ($applications as $application)
                                @php
                                    $canScreen = in_array($application->status, \App\Models\Application::SELECTABLE_STATUSES, true) && $application->documents->contains(fn ($document) => $document->parsing_status === 'success' && $document->parsed_text !== null);
                                    $displayName = $application->full_name ?? $application->documents->first()?->origin_name ?? $application->documents->first()?->file_name ?? 'Candidate #'.$application->id;
                                    $latestScreening = $application->aiScreenings->first();
                                @endphp
                                <li class="group flex items-center gap-4 rounded-xl px-3 py-3 transition-colors duration-200 hover:bg-fill/60">
                                    @can('update', $jobPosting)
                                        <input type="checkbox" name="application_ids[]" value="{{ $application->id }}" id="application-{{ $application->id }}" @disabled(! $canScreen) class="size-5 rounded border-line accent-brand disabled:opacity-40" aria-label="Select {{ $application->full_name ?? 'candidate '.$application->id }}">
                                    @endcan
                                    <x-avatar :name="$displayName" class="size-10 text-sm max-sm:hidden" />
                                    <a href="{{ route('job-postings.candidates.show', [$jobPosting, $application]) }}" class="flex min-w-0 flex-1 flex-col gap-0.5">
                                        <span class="truncate text-sm font-medium transition-colors group-hover:text-brand-fg">{{ $displayName }}</span>
                                        <span class="truncate text-xs text-muted">{{ $application->email ?? 'Email not extracted yet' }}</span>
                                    </a>
                                    @if ($application->latest_match_score !== null)
                                        <x-badge :tone="$scoreTone((int) $application->latest_match_score)" class="tabular-nums">{{ $application->latest_match_score }}/100</x-badge>
                                    @endif
                                    <x-application-status :status="$application->status" :screening="$latestScreening" />
                                    <x-icon name="chevron-right" class="hidden size-4 shrink-0 text-subtle transition duration-200 group-hover:translate-x-0.5 sm:block" />
                                </li>
                            @endforeach
                        </ul>

                        @can('update', $jobPosting)
                            <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                                <x-button type="submit" icon="sparkles">Run AI on selected</x-button>
                                <x-button type="submit" variant="secondary" :formaction="route('job-postings.screening.store', $jobPosting)" form="screen-all" :disabled="$screenableCount === 0">Run AI on all waiting ({{ $screenableCount }})</x-button>
                            </div>
                        @endcan
                    </form>
                    <form id="screen-all" action="{{ route('job-postings.screening.store', $jobPosting) }}" method="POST">@csrf</form>

                    {{ $applications->links() }}
                @endif
            </div>
        </section>

        @can('update', $jobPosting)
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-danger-line/60 px-6 py-5" aria-label="Danger zone">
                <div>
                    <p class="text-sm font-medium">Delete this job posting</p>
                    <p class="text-sm text-muted">Removes the posting together with its candidates and screenings.</p>
                </div>
                <x-button type="button" variant="danger-ghost" data-open-dialog="delete-job-posting" aria-haspopup="dialog" leading="trash">Delete job posting</x-button>
            </section>
        @endcan
    </div>
    @can('update', $jobPosting)
        @php($pdfIntakeFailed = $errors->has('files') || $errors->has('files.*') || (session('intake_rejected') && session('intake_source') === 'pdf'))
        @php($sheetIntakeFailed = $errors->has('sheet') || (session('intake_rejected') && session('intake_source') === 'sheet'))
        @php($googleFormToken = session('google_form_token'))

        <dialog id="delete-job-posting" aria-labelledby="delete-job-posting-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
            <form action="{{ route('job-postings.destroy', $jobPosting) }}" method="POST" class="flex flex-col gap-5 p-6 sm:p-8">
                @csrf
                @method('DELETE')
                <div class="flex items-start gap-4">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-danger-bg text-danger-fg"><x-icon name="alert-triangle" class="size-5" /></span>
                    <div class="flex flex-col gap-2">
                        <h2 id="delete-job-posting-heading" class="text-lg font-medium">Delete this job posting?</h2>
                        <p class="text-sm text-muted wrap-anywhere">
                            <span class="font-medium text-ink">{{ $jobPosting->title }}</span>
                            @if ($jobPosting->applications_count > 0)
                                and its {{ $jobPosting->applications_count }} {{ Str::plural('application', $jobPosting->applications_count) }}, including their documents and AI screenings, will be removed.
                            @else
                                will be removed.
                            @endif
                            This cannot be undone.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <x-button type="button" variant="secondary" data-close-dialog autofocus>Cancel</x-button>
                    <x-button type="submit" variant="danger">Delete job posting</x-button>
                </div>
            </form>
        </dialog>

        <dialog id="upload-candidates" aria-labelledby="upload-candidates-heading" class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="upload-candidates-heading" class="text-lg font-medium">Upload candidates</h2>
                        <p class="text-sm text-muted">Choose where the candidates come from.</p>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-10 shrink-0 items-center justify-center rounded-full border border-line text-muted transition hover:border-subtle/60 hover:text-ink"><x-icon name="x" class="size-[18px]" /></button>
                </div>
                <div class="flex flex-col gap-3">
                    <button type="button" data-open-dialog="upload-pdf" data-close-dialog aria-haspopup="dialog" class="card-hover group flex min-h-11 items-start gap-4 rounded-2xl border border-line p-5 text-left">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-danger-bg text-danger-fg"><x-icon name="file-text" class="size-5" /></span>
                        <span class="flex flex-col gap-1">
                            <span class="text-sm font-medium">PDF files</span>
                            <span class="text-sm text-muted">Upload CVs as PDFs or a ZIP of PDFs. Each PDF becomes one candidate.</span>
                        </span>
                    </button>
                    <button type="button" data-open-dialog="upload-sheet" data-close-dialog aria-haspopup="dialog" class="card-hover group flex min-h-11 items-start gap-4 rounded-2xl border border-line p-5 text-left">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-success-bg text-success-fg"><x-icon name="table" class="size-5" /></span>
                        <span class="flex flex-col gap-1">
                            <span class="text-sm font-medium">Sheet (CSV)</span>
                            <span class="text-sm text-muted">Import a CSV where each row is one candidate, with optional Google Drive links to their files.</span>
                        </span>
                    </button>
                    <button type="button" data-open-dialog="connect-google-form" data-close-dialog aria-haspopup="dialog" class="card-hover group flex min-h-11 items-start gap-4 rounded-2xl border border-line p-5 text-left">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-info-bg text-info-fg"><x-icon name="link" class="size-5" /></span>
                        <span class="flex flex-col gap-1">
                            <span class="text-sm font-medium">Connect Google Form</span>
                            <span class="text-sm text-muted">Every new response to your Google Form arrives here as a candidate, with its PDF uploads.</span>
                        </span>
                    </button>
                </div>
            </div>
        </dialog>

        <dialog id="upload-pdf" aria-labelledby="upload-pdf-heading" @if ($pdfIntakeFailed) data-open-on-load @endif class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="upload-pdf-heading" class="text-lg font-medium">Upload PDF files</h2>
                        <p class="text-sm text-muted">Upload one PDF, several PDFs, or a ZIP of PDFs. Each PDF becomes one candidate for this job. Duplicates are skipped automatically.</p>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-10 shrink-0 items-center justify-center rounded-full border border-line text-muted transition hover:border-subtle/60 hover:text-ink"><x-icon name="x" class="size-[18px]" /></button>
                </div>

                @if (session('intake_rejected') && session('intake_source') === 'pdf')
                    <div role="alert" class="rounded-xl border border-danger-line bg-danger-bg px-5 py-4 text-sm text-danger-fg">
                        <p class="font-medium">{{ count(session('intake_rejected')) }} item(s) could not be imported:</p>
                        <ul class="mt-2 list-disc pl-5">@foreach (session('intake_rejected') as $reason)<li class="wrap-anywhere">{{ $reason }}</li>@endforeach</ul>
                    </div>
                @endif

                <form action="{{ route('job-postings.intake.pdf', $jobPosting) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
                    @csrf
                    <label for="intake-files" data-dropzone @class(['flex min-h-40 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed px-6 py-8 text-center transition duration-200 hover:border-brand hover:bg-brand-soft/40 has-[:focus-visible]:outline-2', 'border-danger' => $errors->has('files') || $errors->has('files.*'), 'border-line' => ! ($errors->has('files') || $errors->has('files.*'))])>
                        <span class="flex size-12 items-center justify-center rounded-full bg-fill text-muted"><x-icon name="upload" class="size-6" /></span>
                        <span class="text-sm font-medium">Drag and drop PDF or ZIP files here, or click to browse</span>
                        <span class="text-xs text-muted">Up to 50 files, 50 MB each</span>
                        <span data-dropzone-summary class="text-xs text-muted wrap-anywhere" aria-live="polite"></span>
                        <input id="intake-files" type="file" name="files[]" accept=".pdf,.zip,application/pdf,application/zip" multiple required class="sr-only">
                    </label>
                    @foreach ($errors->get('files') as $message)<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@endforeach
                    @foreach ($errors->get('files.*') as $messages)@foreach ($messages as $message)<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@endforeach @endforeach
                    <div class="flex justify-end gap-3">
                        <x-button type="button" variant="secondary" data-open-dialog="upload-candidates" data-close-dialog>Back</x-button>
                        <x-primary-button>Upload candidates</x-primary-button>
                    </div>
                </form>
            </div>
        </dialog>

        <dialog id="upload-sheet" aria-labelledby="upload-sheet-heading" @if ($sheetIntakeFailed) data-open-on-load @endif class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="upload-sheet-heading" class="text-lg font-medium">Import from a sheet</h2>
                        <p class="text-sm text-muted">Upload a CSV export where each row is one candidate. Columns can be anything. Google Drive links in a row (CV, cover letter, portfolio) are downloaded as that candidate's documents, so the files must be PDFs shared as "Anyone with the link".</p>
                        <a href="{{ asset('examples/candidates-example.csv') }}" download class="inline-flex min-h-11 items-center gap-1.5 self-start text-sm font-medium text-brand-fg underline underline-offset-4"><x-icon name="download" class="size-4" />Download example sheet</a>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-10 shrink-0 items-center justify-center rounded-full border border-line text-muted transition hover:border-subtle/60 hover:text-ink"><x-icon name="x" class="size-[18px]" /></button>
                </div>

                @if (session('intake_rejected') && session('intake_source') === 'sheet')
                    <div role="alert" class="rounded-xl border border-danger-line bg-danger-bg px-5 py-4 text-sm text-danger-fg">
                        <p class="font-medium">{{ count(session('intake_rejected')) }} item(s) could not be imported:</p>
                        <ul class="mt-2 list-disc pl-5">@foreach (session('intake_rejected') as $reason)<li class="wrap-anywhere">{{ $reason }}</li>@endforeach</ul>
                    </div>
                @endif

                <form action="{{ route('job-postings.intake.sheet', $jobPosting) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
                    @csrf
                    <label for="intake-sheet" data-dropzone @class(['flex min-h-40 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed px-6 py-8 text-center transition duration-200 hover:border-brand hover:bg-brand-soft/40 has-[:focus-visible]:outline-2', 'border-danger' => $errors->has('sheet'), 'border-line' => ! $errors->has('sheet')])>
                        <span class="flex size-12 items-center justify-center rounded-full bg-fill text-muted"><x-icon name="upload" class="size-6" /></span>
                        <span class="text-sm font-medium">Drag and drop a CSV file here, or click to browse</span>
                        <span class="text-xs text-muted">One file, up to 5 MB and 500 candidates</span>
                        <span data-dropzone-summary class="text-xs text-muted wrap-anywhere" aria-live="polite"></span>
                        <input id="intake-sheet" type="file" name="sheet" accept=".csv,text/csv" required class="sr-only">
                    </label>
                    @foreach ($errors->get('sheet') as $message)<p role="alert" class="flex items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>@endforeach
                    <div class="flex justify-end gap-3">
                        <x-button type="button" variant="secondary" data-open-dialog="upload-candidates" data-close-dialog>Back</x-button>
                        <x-primary-button>Import sheet</x-primary-button>
                    </div>
                </form>
            </div>
        </dialog>

        <dialog id="connect-google-form" aria-labelledby="connect-google-form-heading" @if (session('intake_source') === 'google_form') data-open-on-load @endif class="m-auto w-[calc(100%-2rem)] max-w-2xl rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="connect-google-form-heading" class="text-lg font-medium">Connect a Google Form</h2>
                        <p class="text-sm text-muted">A script in your form sends every new response here as it is submitted. Answers become the candidate's profile, and uploaded PDFs become their documents. Responses only arrive while this job posting is open.</p>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-10 shrink-0 items-center justify-center rounded-full border border-line text-muted transition hover:border-subtle/60 hover:text-ink"><x-icon name="x" class="size-[18px]" /></button>
                </div>

                <p class="flex items-center gap-2 text-sm">
                    @if ($jobPosting->hasGoogleForm())
                        <span class="size-2 rounded-full bg-success" aria-hidden="true"></span><span class="font-medium">Connected</span><span class="text-muted">· a form token is active</span>
                    @else
                        <span class="size-2 rounded-full bg-line" aria-hidden="true"></span><span class="font-medium">Not connected</span>
                    @endif
                </p>

                @if ($googleFormToken)
                    <div class="flex flex-col gap-3">
                        <p role="status" class="rounded-xl border border-warning-line bg-warning-bg px-5 py-4 text-sm text-warning-fg">Copy this script now. Its token is shown only once; generate a new one if you lose it.</p>
                        <ol class="flex list-decimal flex-col gap-1.5 pl-5 text-sm text-muted">
                            <li>Open your form in Google Forms, then choose <span class="font-medium text-ink">⋮ → Apps Script</span>.</li>
                            <li>Replace the code in the editor with the script below and save.</li>
                            <li>Open <span class="font-medium text-ink">Triggers → Add trigger</span>, choose function <span class="font-medium text-ink">onFormSubmit</span>, event source <span class="font-medium text-ink">From form</span>, event type <span class="font-medium text-ink">On form submit</span>, then save and allow access.</li>
                        </ol>
                        <label for="google-form-script" class="sr-only">Apps Script for your Google Form</label>
                        <textarea id="google-form-script" readonly rows="12" spellcheck="false" class="w-full rounded-xl border border-line bg-canvas p-4 font-mono text-xs leading-relaxed">{{ view('job-postings._google-form-script', ['webhookUrl' => route('webhooks.google-form'), 'token' => $googleFormToken])->render() }}</textarea>
                        <x-button type="button" variant="secondary" data-copy="google-form-script" icon="copy" class="self-start">Copy script</x-button>
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <x-button type="button" variant="secondary" data-open-dialog="upload-candidates" data-close-dialog>Back</x-button>
                    @if ($jobPosting->hasGoogleForm())
                        <form action="{{ route('job-postings.google-form.destroy', $jobPosting) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="danger-ghost">Disconnect</x-button>
                        </form>
                    @endif
                    <form action="{{ route('job-postings.google-form.store', $jobPosting) }}" method="POST">
                        @csrf
                        <x-primary-button>{{ $jobPosting->hasGoogleForm() ? 'Regenerate token' : 'Generate script' }}</x-primary-button>
                    </form>
                </div>
                @if ($jobPosting->hasGoogleForm())
                    <p class="text-xs text-muted">Regenerating stops the current script from sending responses until you paste the new one.</p>
                @endif
            </div>
        </dialog>
    @endcan
</x-dashboard-layout>
