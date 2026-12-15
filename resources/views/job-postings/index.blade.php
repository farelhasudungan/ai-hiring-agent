@php
    $statusTones = ['draft' => 'neutral', 'open' => 'success', 'closed' => 'outline'];
@endphp

<x-dashboard-layout title="Job postings">
    <div class="flex flex-col gap-8">
        <x-page-header title="Job postings" eyebrow="Hiring">
            @can('create', \App\Models\JobPosting::class)
                <x-slot:actions>
                    <x-button :href="route('job-postings.create')" leading="plus">New job posting</x-button>
                </x-slot:actions>
            @endcan
        </x-page-header>

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <nav aria-label="Filter by status" class="flex flex-wrap gap-2 text-sm">
                @foreach ([null => 'All', 'draft' => 'Draft', 'open' => 'Open', 'closed' => 'Closed'] as $value => $label)
                    <a href="{{ route('job-postings.index', $value ? ['status' => $value] : []) }}" @if (request('status') == $value) aria-current="page" @endif
                        @class(['inline-flex min-h-10 items-center rounded-full border px-4 font-medium transition duration-200', 'border-ink bg-ink text-paper' => request('status') == $value, 'border-line text-muted hover:border-subtle/60 hover:text-ink' => request('status') != $value])>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($jobPostings->count() > 1)
                <div class="relative w-full sm:max-w-xs">
                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-subtle" />
                    <label for="posting-filter" class="sr-only">Search job postings on this page</label>
                    <input id="posting-filter" type="search" data-filter-input="job-posting-list" placeholder="Search this page…" autocomplete="off" class="field min-h-11 pl-10">
                </div>
            @endif
        </div>

        <div id="job-posting-list" class="stagger flex flex-col gap-3" data-filter-list>
        @forelse ($jobPostings as $jobPosting)
            <a href="{{ route('job-postings.show', $jobPosting) }}" data-filter-item="{{ \Illuminate\Support\Str::lower($jobPosting->title.' '.$jobPosting->department.' '.$jobPosting->location) }}" class="card card-hover group flex animate-fade-up items-center gap-4 p-5 sm:p-6">
                <span class="hidden size-11 shrink-0 items-center justify-center rounded-xl bg-fill text-muted transition duration-300 group-hover:bg-brand-soft group-hover:text-brand-fg sm:flex"><x-icon name="briefcase" class="size-5" /></span>
                <div class="flex min-w-0 flex-1 flex-col gap-2">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2 class="text-lg font-medium tracking-tight wrap-anywhere">{{ $jobPosting->title }}</h2>
                        <x-badge :tone="$statusTones[$jobPosting->status] ?? 'neutral'" :dot="$jobPosting->status === 'open'" class="capitalize">{{ $jobPosting->status }}</x-badge>
                    </div>
                    <p class="text-sm text-muted">{{ collect([$jobPosting->department, $jobPosting->location])->filter()->join(' · ') ?: 'No department or location' }} · {{ $jobPosting->applications_count }} {{ \Illuminate\Support\Str::plural('application', $jobPosting->applications_count) }}</p>
                </div>
                <x-icon name="chevron-right" class="size-5 shrink-0 text-subtle transition duration-200 group-hover:translate-x-1 group-hover:text-ink" />
            </a>
        @empty
            <x-empty-state icon="briefcase" title="No job postings yet">
                Create your first job posting to start collecting and screening applicants.
                @can('create', \App\Models\JobPosting::class)
                    <x-slot:action><x-button :href="route('job-postings.create')" leading="plus" size="sm">New job posting</x-button></x-slot:action>
                @endcan
            </x-empty-state>
        @endforelse
        </div>

        <p data-filter-empty hidden class="rounded-2xl border border-dashed border-line p-8 text-center text-sm text-muted">No job postings on this page match your search.</p>

        {{ $jobPostings->links() }}
    </div>
</x-dashboard-layout>
