<x-dashboard-layout title="Find candidates" flush>
    <x-chat-tabs :conversations="$conversations">
        <section class="relative flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto" aria-labelledby="chat-heading">
            <div class="pointer-events-none absolute inset-x-0 top-0 h-72 bg-[radial-gradient(ellipse_at_top,color-mix(in_oklab,var(--color-brand)_14%,transparent),transparent_70%)]" aria-hidden="true"></div>

            <form action="{{ route('chat.store') }}" method="POST" class="relative mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center gap-8 px-4 py-10">
                @csrf

                <div class="flex flex-col items-center gap-3 text-center">
                    <span class="flex size-14 animate-float items-center justify-center rounded-2xl bg-ink text-xl font-bold text-paper shadow-lift" aria-hidden="true">R</span>
                    <h1 id="chat-heading" class="text-3xl leading-tight font-medium tracking-tight sm:text-4xl">Who are you looking for?</h1>
                    <p class="max-w-md text-sm leading-relaxed text-muted">Ask in plain language. I search the resumes and AI screenings you already have.</p>
                </div>

                @unless ($hasAiProvider)
                    <p role="alert" class="flex items-start gap-2 rounded-xl border border-warning-line bg-warning-bg px-4 py-3 text-sm text-warning-fg"><x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" /><span>Set up an AI provider in <a href="{{ route('settings.ai.edit') }}" class="font-medium underline">AI settings</a> before using the chat.</span></p>
                @endunless

                <x-chat-composer :max-length="\App\Http\Requests\StoreChatMessageRequest::MAX_LENGTH" :disabled="! $hasAiProvider" :ai-settings="$aiSettings" :selected-ai-setting-id="$selectedAiSettingId">{{ old('message') }}</x-chat-composer>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    <label for="job_id" class="inline-flex items-center gap-1.5 text-sm text-muted"><x-icon name="briefcase" class="size-4" />Search in</label>
                    <select id="job_id" name="job_id" class="min-h-11 rounded-full border border-line bg-paper px-4 text-sm transition hover:border-subtle/60">
                        <option value="">All job postings</option>
                        @foreach ($jobPostings as $jobPosting)
                            <option value="{{ $jobPosting->id }}" @selected((int) old('job_id', $selectedJobId) === $jobPosting->id)>{{ $jobPosting->title }}</option>
                        @endforeach
                    </select>
                </div>
                @error('job_id')<p role="alert" class="flex items-center justify-center gap-1.5 text-center text-sm text-danger-fg"><x-icon name="alert-circle" class="size-4" />{{ $message }}</p>@enderror
                @error('message')<p role="alert" class="flex items-center justify-center gap-1.5 text-center text-sm text-danger-fg"><x-icon name="alert-circle" class="size-4" />{{ $message }}</p>@enderror

                <div class="stagger grid gap-3 sm:grid-cols-3" role="group" aria-label="Example questions">
                    @foreach ([['Laravel developers with 3+ years of experience', 'search'], ['Top 5 candidates by AI score', 'trending-up'], ['Who knows Docker and PostgreSQL?', 'layers']] as [$example, $exampleIcon])
                        <button type="button" data-chat-example="{{ $example }}" class="card card-hover group flex animate-fade-up flex-col items-start gap-3 p-4 text-left text-sm text-muted hover:text-ink">
                            <span class="flex size-8 items-center justify-center rounded-lg bg-fill text-muted transition duration-300 group-hover:bg-brand-soft group-hover:text-brand-fg"><x-icon :name="$exampleIcon" class="size-4" /></span>
                            {{ $example }}
                        </button>
                    @endforeach
                </div>
            </form>
        </section>
    </x-chat-tabs>
</x-dashboard-layout>
