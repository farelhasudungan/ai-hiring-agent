<x-dashboard-layout title="Overview">
    <div class="flex flex-col gap-8">
        <div class="flex min-w-0 flex-col gap-3">
            <p class="eyebrow">{{ $company ? $company->name : 'Overview' }}</p>
            <h1 class="text-3xl leading-tight font-medium tracking-tight wrap-anywhere sm:text-4xl xl:text-5xl"><span data-greeting>Welcome</span>, {{ $user->name }}.</h1>
            @if ($company)
                <p class="max-w-xl text-sm leading-6 text-muted">Here is where your hiring stands. Post a role, let the AI screen applicants, then make the final call yourself.</p>
            @endif
        </div>

        @if ($company)
            <section class="stagger grid gap-4 sm:grid-cols-2 sm:gap-6" aria-label="Hiring statistics">
                <a href="{{ route('job-postings.index') }}" class="card card-hover group flex animate-fade-up flex-col gap-4 p-6 sm:p-8">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-muted">Job postings</p>
                        <span class="flex size-10 items-center justify-center rounded-xl bg-brand-soft text-brand-fg transition duration-300 group-hover:scale-110 group-hover:-rotate-6"><x-icon name="briefcase" class="size-5" /></span>
                    </div>
                    <p class="text-5xl font-medium tracking-tight tabular-nums" data-count-up="{{ $jobPostingCount }}">{{ number_format($jobPostingCount) }}</p>
                    <p class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-fg">Manage postings <x-icon name="arrow-right" class="size-4 transition-transform duration-200 group-hover:translate-x-1" /></p>
                </a>
                <div class="card flex animate-fade-up flex-col gap-4 p-6 sm:p-8">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-muted">Applicants</p>
                        <span class="flex size-10 items-center justify-center rounded-xl bg-success-bg text-success-fg"><x-icon name="users" class="size-5" /></span>
                    </div>
                    <p class="text-5xl font-medium tracking-tight tabular-nums" data-count-up="{{ $applicationCount }}">{{ number_format($applicationCount) }}</p>
                    <p class="text-sm text-muted">Across all of your job postings.</p>
                </div>
            </section>

            <section class="flex flex-col gap-4" aria-labelledby="quick-actions-heading">
                <h2 id="quick-actions-heading" class="eyebrow">Quick actions</h2>
                <div class="stagger grid gap-4 md:grid-cols-3">
                    @foreach ([
                        ['job-postings.create', 'plus', 'Post a new job', 'Describe the role and start collecting applicants.'],
                        ['chat.index', 'message-square', 'Find candidates', 'Ask the AI to search every stored resume.'],
                        ['settings.ai.edit', 'sparkles', 'AI settings', 'Connect Claude, OpenAI, Gemini or OpenRouter.'],
                    ] as [$routeName, $icon, $label, $text])
                        <a href="{{ route($routeName) }}" class="card card-hover group flex animate-fade-up items-start gap-4 p-5">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-fill text-ink transition duration-300 group-hover:bg-ink group-hover:text-paper"><x-icon :name="$icon" class="size-5" /></span>
                            <span class="flex min-w-0 flex-col gap-1">
                                <span class="flex items-center gap-1.5 text-sm font-medium">{{ $label }} <x-icon name="arrow-up-right" class="size-3.5 text-subtle transition duration-200 group-hover:translate-x-0.5 group-hover:-translate-y-0.5" /></span>
                                <span class="text-sm leading-5 text-muted">{{ $text }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>

            @if ($jobPostingCount === 0)
                <section class="card flex flex-col gap-5 p-6 sm:p-8" aria-labelledby="getting-started-heading">
                    <div class="flex flex-col gap-1">
                        <h2 id="getting-started-heading" class="text-lg font-medium">Getting started</h2>
                        <p class="text-sm text-muted">Three steps from an empty workspace to your first shortlist.</p>
                    </div>
                    <ol class="flex flex-col gap-4">
                        @foreach ([
                            ['Post your first job', 'Add the role, requirements and location.'],
                            ['Upload resumes', 'Drop in PDFs, a ZIP of resumes, or a CSV.'],
                            ['Run the AI screening', 'Review scores, then shortlist or reject.'],
                        ] as $index => [$step, $text])
                            <li class="flex items-start gap-4">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full border border-line font-mono text-xs text-muted">{{ $index + 1 }}</span>
                                <div class="flex flex-col gap-0.5"><p class="text-sm font-medium">{{ $step }}</p><p class="text-sm text-muted">{{ $text }}</p></div>
                            </li>
                        @endforeach
                    </ol>
                    <div><x-button :href="route('job-postings.create')" icon="arrow-right">Post a job</x-button></div>
                </section>
            @endif
        @else
            <section class="card flex animate-fade-up flex-col items-start gap-5 p-6 sm:p-10">
                <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-fg"><x-icon name="building" class="size-6" /></span>
                <p class="max-w-md text-sm leading-relaxed text-muted">Set up your company to start tracking job postings and applicants.</p>
                <x-button :href="route('companies.create')" icon="arrow-up-right">Create your company</x-button>
            </section>
        @endif
    </div>
</x-dashboard-layout>
