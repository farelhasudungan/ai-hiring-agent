<x-dashboard-layout :title="$jobPosting->title">
    <div class="flex flex-col gap-8">
        <div class="flex flex-col gap-3">
            <a href="{{ route('job-postings.index') }}" class="text-sm text-muted underline underline-offset-4">← All job postings</a>

            <div class="flex flex-wrap items-start justify-between gap-6">
                <div class="flex min-w-0 flex-col gap-3">
                    <h1 class="text-3xl leading-tight font-medium tracking-tight wrap-anywhere sm:text-4xl">{{ $jobPosting->title }}</h1>
                    <div class="flex flex-wrap items-center gap-3">
                        <p class="text-sm text-muted">{{ collect([$jobPosting->department, $jobPosting->location])->filter()->join(' · ') ?: 'No department or location' }}</p>
                        <span class="rounded-full bg-canvas px-3 py-1.5 text-xs capitalize">{{ $jobPosting->status }}</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-3 sm:min-h-12">
                    @can('update', $jobPosting)
                        <button type="button" data-open-dialog="upload-candidates" aria-haspopup="dialog" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-brand px-5 text-sm font-medium text-white transition hover:bg-brand/90">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Upload candidates
                        </button>
                    @endcan
                </div>
            </div>
        </div>

        <section class="flex flex-col gap-6 rounded-2xl border border-line/60 bg-paper p-6 sm:p-8">
            <dl class="grid gap-6 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5"><dt class="text-xs text-muted">Minimum experience</dt><dd class="text-sm font-medium">{{ $jobPosting->min_experience_years !== null ? $jobPosting->min_experience_years . ' years' : 'Not specified' }}</dd></div>
                <div class="flex flex-col gap-1.5"><dt class="text-xs text-muted">Applications</dt><dd class="text-sm font-medium">{{ $jobPosting->applications_count }}</dd></div>
            </dl>

            <div class="flex flex-col gap-2"><h2 class="text-sm font-medium">Description</h2><p class="text-sm leading-relaxed whitespace-pre-line text-muted">{{ $jobPosting->description }}</p></div>

            @if ($jobPosting->requirements)
                <div class="flex flex-col gap-2"><h2 class="text-sm font-medium">Requirements</h2><p class="text-sm leading-relaxed whitespace-pre-line text-muted">{{ $jobPosting->requirements }}</p></div>
            @endif

            <div class="flex flex-col gap-2">
                <h2 class="text-sm font-medium">Required skills</h2>
                <ul class="flex flex-wrap gap-2">@foreach ($jobPosting->required_skills as $skill)<li class="rounded-full bg-canvas px-3 py-1.5 text-xs">{{ $skill }}</li>@endforeach</ul>
            </div>

            @if (! empty($jobPosting->nice_to_have))
                <div class="flex flex-col gap-2">
                    <h2 class="text-sm font-medium">Nice to have</h2>
                    <ul class="flex flex-wrap gap-2">@foreach ($jobPosting->nice_to_have as $skill)<li class="rounded-full border border-line px-3 py-1.5 text-xs">{{ $skill }}</li>@endforeach</ul>
                </div>
            @endif
        </section>

        <section class="flex flex-col gap-4 rounded-2xl border border-line/60 bg-paper p-6 sm:p-8" aria-labelledby="candidates-heading" data-live-candidates @if ($hasCandidatesInProgress) data-poll @endif>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h2 id="candidates-heading" class="text-lg font-medium">Candidates</h2>
                <p class="text-xs text-muted" data-live="candidate-count">{{ $screenableCount }} waiting for AI screening</p>
            </div>

            @error('screening')<p role="alert" class="rounded-xl border border-red-700 px-6 py-4 text-sm text-red-800">{{ $message }}</p>@enderror

            <div class="flex flex-col gap-4" data-live="candidate-list">
                @if ($applications->isEmpty())
                    <p class="rounded-2xl border border-dashed border-line p-8 text-center text-sm text-muted">No candidates yet. Upload PDFs to get started.</p>
                @else
                    <form action="{{ route('job-postings.screening.store', $jobPosting) }}" method="POST" class="flex flex-col gap-4">
                        @csrf
                        <ul class="flex flex-col divide-y divide-line/60">
                            @foreach ($applications as $application)
                                @php($canScreen = in_array($application->status, \App\Models\Application::SELECTABLE_STATUSES, true) && $application->documents->contains(fn ($document) => $document->parsing_status === 'success' && $document->parsed_text !== null))
                                <li class="flex items-center gap-4 py-3">
                                    @can('update', $jobPosting)
                                        <input type="checkbox" name="application_ids[]" value="{{ $application->id }}" id="application-{{ $application->id }}" @disabled(! $canScreen) class="size-5 rounded border-line disabled:opacity-40" aria-label="Select {{ $application->full_name ?? 'candidate '.$application->id }}">
                                    @endcan
                                    <a href="{{ route('job-postings.candidates.show', [$jobPosting, $application]) }}" class="flex min-w-0 flex-1 flex-col gap-0.5 hover:underline">
                                        <span class="truncate text-sm font-medium">{{ $application->full_name ?? $application->documents->first()?->origin_name ?? $application->documents->first()?->file_name ?? 'Candidate #'.$application->id }}</span>
                                        <span class="truncate text-xs text-muted">{{ $application->email ?? 'Email not extracted yet' }}</span>
                                    </a>
                                    @if ($application->latest_match_score !== null)
                                        <span class="rounded-full bg-green-50 px-3 py-1.5 text-xs font-medium text-green-800">{{ $application->latest_match_score }}/100</span>
                                    @endif
                                    <x-application-status :status="$application->status" />
                                </li>
                            @endforeach
                        </ul>

                        @can('update', $jobPosting)
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-brand px-5 text-sm font-medium text-white transition hover:bg-brand/90">Run AI on selected</button>
                                <button type="submit" formaction="{{ route('job-postings.screening.store', $jobPosting) }}" form="screen-all" @disabled($screenableCount === 0) class="inline-flex min-h-11 items-center rounded-xl border border-line px-5 text-sm font-medium transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-50">Run AI on all waiting ({{ $screenableCount }})</button>
                            </div>
                        @endcan
                    </form>
                    <form id="screen-all" action="{{ route('job-postings.screening.store', $jobPosting) }}" method="POST">@csrf</form>

                    {{ $applications->links() }}
                @endif
            </div>
        </section>

        @can('update', $jobPosting)
            <div class="flex flex-wrap items-center justify-between gap-4">
                <button type="button" data-open-dialog="delete-job-posting" aria-haspopup="dialog" class="inline-flex min-h-11 items-center text-sm text-red-800 underline underline-offset-4">Delete job posting</button>
                <a href="{{ route('job-postings.edit', $jobPosting) }}" class="inline-flex min-h-11 items-center rounded-xl bg-brand px-6 text-sm font-medium text-white transition hover:bg-brand/90">Edit job posting</a>
            </div>
        @endcan
    </div>
    @can('update', $jobPosting)
        @php($pdfIntakeFailed = $errors->has('files') || $errors->has('files.*') || (session('intake_rejected') && session('intake_source') === 'pdf'))
        @php($sheetIntakeFailed = $errors->has('sheet') || (session('intake_rejected') && session('intake_source') === 'sheet'))
        @php($googleFormToken = session('google_form_token'))

        <dialog id="delete-job-posting" aria-labelledby="delete-job-posting-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-line bg-paper p-0 text-ink backdrop:bg-ink/40">
            <form action="{{ route('job-postings.destroy', $jobPosting) }}" method="POST" class="flex flex-col gap-5 p-6 sm:p-8">
                @csrf
                @method('DELETE')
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
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" data-close-dialog autofocus class="inline-flex min-h-11 items-center rounded-xl border border-line px-5 text-sm font-medium transition hover:bg-zinc-50">Cancel</button>
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-red-700 px-5 text-sm font-medium text-white transition hover:bg-red-800">Delete job posting</button>
                </div>
            </form>
        </dialog>

        <dialog id="upload-candidates"aria-labelledby="upload-candidates-heading" class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl border border-line bg-paper p-0 text-ink backdrop:bg-ink/40">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="upload-candidates-heading" class="text-lg font-medium">Upload candidates</h2>
                        <p class="text-sm text-muted">Choose where the candidates come from.</p>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-11 shrink-0 items-center justify-center rounded-full border border-line text-lg">×</button>
                </div>
                <div class="flex flex-col gap-3">
                    <button type="button" data-open-dialog="upload-pdf" data-close-dialog aria-haspopup="dialog" class="flex min-h-11 items-start gap-4 rounded-2xl border border-line p-5 text-left transition hover:bg-zinc-50">
                        <svg class="mt-0.5 size-6 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Zm0 0v5h5M9 13h6M9 17h6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="flex flex-col gap-1">
                            <span class="text-sm font-medium">PDF files</span>
                            <span class="text-sm text-muted">Upload CVs as PDFs or a ZIP of PDFs. Each PDF becomes one candidate.</span>
                        </span>
                    </button>
                    <button type="button" data-open-dialog="upload-sheet" data-close-dialog aria-haspopup="dialog" class="flex min-h-11 items-start gap-4 rounded-2xl border border-line p-5 text-left transition hover:bg-zinc-50">
                        <svg class="mt-0.5 size-6 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M4 6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6Zm0 4h16M4 15h16M10 4v16" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="flex flex-col gap-1">
                            <span class="text-sm font-medium">Sheet (CSV)</span>
                            <span class="text-sm text-muted">Import a CSV where each row is one candidate, with optional Google Drive links to their files.</span>
                        </span>
                    </button>
                    <button type="button" data-open-dialog="connect-google-form" data-close-dialog aria-haspopup="dialog" class="flex min-h-11 items-start gap-4 rounded-2xl border border-line p-5 text-left transition hover:bg-zinc-50">
                        <svg class="mt-0.5 size-6 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="flex flex-col gap-1">
                            <span class="text-sm font-medium">Connect Google Form</span>
                            <span class="text-sm text-muted">Every new response to your Google Form arrives here as a candidate, with its PDF uploads.</span>
                        </span>
                    </button>
                </div>
            </div>
        </dialog>

        <dialog id="upload-pdf" aria-labelledby="upload-pdf-heading" @if ($pdfIntakeFailed) data-open-on-load @endif class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl border border-line bg-paper p-0 text-ink backdrop:bg-ink/40">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="upload-pdf-heading" class="text-lg font-medium">Upload PDF files</h2>
                        <p class="text-sm text-muted">Upload one PDF, several PDFs, or a ZIP of PDFs. Each PDF becomes one candidate for this job. Duplicates are skipped automatically.</p>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-11 shrink-0 items-center justify-center rounded-full border border-line text-lg">×</button>
                </div>

                @if (session('intake_rejected') && session('intake_source') === 'pdf')
                    <div role="alert" class="rounded-xl border border-red-700/40 px-5 py-4 text-sm text-red-800">
                        <p class="font-medium">{{ count(session('intake_rejected')) }} item(s) could not be imported:</p>
                        <ul class="mt-2 list-disc pl-5">@foreach (session('intake_rejected') as $reason)<li class="wrap-anywhere">{{ $reason }}</li>@endforeach</ul>
                    </div>
                @endif

                <form action="{{ route('job-postings.intake.pdf', $jobPosting) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
                    @csrf
                    <label for="intake-files" data-dropzone @class(['flex min-h-40 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed px-6 py-8 text-center transition hover:bg-zinc-50 has-[:focus-visible]:outline-2', 'border-red-700' => $errors->has('files') || $errors->has('files.*'), 'border-line' => ! ($errors->has('files') || $errors->has('files.*'))])>
                        <svg class="size-8 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="text-sm font-medium">Drag and drop PDF or ZIP files here, or click to browse</span>
                        <span class="text-xs text-muted">Up to 50 files, 50 MB each</span>
                        <span data-dropzone-summary class="text-xs text-muted wrap-anywhere" aria-live="polite"></span>
                        <input id="intake-files" type="file" name="files[]" accept=".pdf,.zip,application/pdf,application/zip" multiple required class="sr-only">
                    </label>
                    @foreach ($errors->get('files') as $message)<p role="alert" class="text-sm text-red-800">{{ $message }}</p>@endforeach
                    @foreach ($errors->get('files.*') as $messages)@foreach ($messages as $message)<p role="alert" class="text-sm text-red-800">{{ $message }}</p>@endforeach @endforeach
                    <div class="flex justify-end gap-3">
                        <button type="button" data-open-dialog="upload-candidates" data-close-dialog class="inline-flex min-h-11 items-center rounded-xl border border-line px-5 text-sm">Back</button>
                        <x-primary-button>Upload candidates</x-primary-button>
                    </div>
                </form>
            </div>
        </dialog>

        <dialog id="upload-sheet" aria-labelledby="upload-sheet-heading" @if ($sheetIntakeFailed) data-open-on-load @endif class="m-auto w-[calc(100%-2rem)] max-w-xl rounded-2xl border border-line bg-paper p-0 text-ink backdrop:bg-ink/40">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="upload-sheet-heading" class="text-lg font-medium">Import from a sheet</h2>
                        <p class="text-sm text-muted">Upload a CSV export where each row is one candidate. Columns can be anything. Google Drive links in a row (CV, cover letter, portfolio) are downloaded as that candidate's documents, so the files must be PDFs shared as "Anyone with the link".</p>
                        <a href="{{ asset('examples/candidates-example.csv') }}" download class="inline-flex min-h-11 items-center self-start text-sm underline underline-offset-4">Download example sheet</a>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-11 shrink-0 items-center justify-center rounded-full border border-line text-lg">×</button>
                </div>

                @if (session('intake_rejected') && session('intake_source') === 'sheet')
                    <div role="alert" class="rounded-xl border border-red-700/40 px-5 py-4 text-sm text-red-800">
                        <p class="font-medium">{{ count(session('intake_rejected')) }} item(s) could not be imported:</p>
                        <ul class="mt-2 list-disc pl-5">@foreach (session('intake_rejected') as $reason)<li class="wrap-anywhere">{{ $reason }}</li>@endforeach</ul>
                    </div>
                @endif

                <form action="{{ route('job-postings.intake.sheet', $jobPosting) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
                    @csrf
                    <label for="intake-sheet" data-dropzone @class(['flex min-h-40 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed px-6 py-8 text-center transition hover:bg-zinc-50 has-[:focus-visible]:outline-2', 'border-red-700' => $errors->has('sheet'), 'border-line' => ! $errors->has('sheet')])>
                        <svg class="size-8 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="text-sm font-medium">Drag and drop a CSV file here, or click to browse</span>
                        <span class="text-xs text-muted">One file, up to 5 MB and 500 candidates</span>
                        <span data-dropzone-summary class="text-xs text-muted wrap-anywhere" aria-live="polite"></span>
                        <input id="intake-sheet" type="file" name="sheet" accept=".csv,text/csv" required class="sr-only">
                    </label>
                    @foreach ($errors->get('sheet') as $message)<p role="alert" class="text-sm text-red-800">{{ $message }}</p>@endforeach
                    <div class="flex justify-end gap-3">
                        <button type="button" data-open-dialog="upload-candidates" data-close-dialog class="inline-flex min-h-11 items-center rounded-xl border border-line px-5 text-sm">Back</button>
                        <x-primary-button>Import sheet</x-primary-button>
                    </div>
                </form>
            </div>
        </dialog>

        <dialog id="connect-google-form" aria-labelledby="connect-google-form-heading" @if (session('intake_source') === 'google_form') data-open-on-load @endif class="m-auto w-[calc(100%-2rem)] max-w-2xl rounded-2xl border border-line bg-paper p-0 text-ink backdrop:bg-ink/40">
            <div class="flex flex-col gap-5 p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <h2 id="connect-google-form-heading" class="text-lg font-medium">Connect a Google Form</h2>
                        <p class="text-sm text-muted">A script in your form sends every new response here as it is submitted. Answers become the candidate's profile, and uploaded PDFs become their documents. Responses only arrive while this job posting is open.</p>
                    </div>
                    <button type="button" data-close-dialog aria-label="Close" class="flex size-11 shrink-0 items-center justify-center rounded-full border border-line text-lg">×</button>
                </div>

                <p class="flex items-center gap-2 text-sm">
                    @if ($jobPosting->hasGoogleForm())
                        <span class="size-2 rounded-full bg-green-700" aria-hidden="true"></span><span class="font-medium">Connected</span><span class="text-muted">· a form token is active</span>
                    @else
                        <span class="size-2 rounded-full bg-line" aria-hidden="true"></span><span class="font-medium">Not connected</span>
                    @endif
                </p>

                @if ($googleFormToken)
                    <div class="flex flex-col gap-3">
                        <p role="status" class="rounded-xl border border-amber-700/40 bg-amber-50 px-5 py-4 text-sm text-amber-900">Copy this script now. Its token is shown only once; generate a new one if you lose it.</p>
                        <ol class="flex list-decimal flex-col gap-1.5 pl-5 text-sm text-muted">
                            <li>Open your form in Google Forms, then choose <span class="font-medium text-ink">⋮ → Apps Script</span>.</li>
                            <li>Replace the code in the editor with the script below and save.</li>
                            <li>Open <span class="font-medium text-ink">Triggers → Add trigger</span>, choose function <span class="font-medium text-ink">onFormSubmit</span>, event source <span class="font-medium text-ink">From form</span>, event type <span class="font-medium text-ink">On form submit</span>, then save and allow access.</li>
                        </ol>
                        <label for="google-form-script" class="sr-only">Apps Script for your Google Form</label>
                        <textarea id="google-form-script" readonly rows="12" spellcheck="false" class="w-full rounded-xl border border-line bg-canvas p-4 font-mono text-xs leading-relaxed">{{ view('job-postings._google-form-script', ['webhookUrl' => route('webhooks.google-form'), 'token' => $googleFormToken])->render() }}</textarea>
                        <button type="button" data-copy="google-form-script" class="inline-flex min-h-11 items-center self-start rounded-xl border border-line px-5 text-sm font-medium transition hover:bg-zinc-50">Copy script</button>
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button" data-open-dialog="upload-candidates" data-close-dialog class="inline-flex min-h-11 items-center rounded-xl border border-line px-5 text-sm">Back</button>
                    @if ($jobPosting->hasGoogleForm())
                        <form action="{{ route('job-postings.google-form.destroy', $jobPosting) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl border border-red-700/40 px-5 text-sm font-medium text-red-800 transition hover:bg-red-50">Disconnect</button>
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
