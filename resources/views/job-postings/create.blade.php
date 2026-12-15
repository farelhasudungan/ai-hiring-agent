<x-dashboard-layout title="New job posting">
    <section class="card mx-auto flex w-full max-w-4xl flex-col gap-8 p-6 sm:p-10" aria-labelledby="job-posting-heading">
        <x-page-header id="job-posting-heading" title="Create a job posting" eyebrow="Job postings" :back="route('job-postings.index')" backLabel="All job postings" />

        <form action="{{ route('job-postings.store') }}" method="POST" class="flex flex-col gap-8">
            @csrf
            @include('job-postings._form')
            <div class="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-6">
                <a href="{{ route('job-postings.index') }}" class="inline-flex min-h-11 items-center text-sm text-muted underline underline-offset-4 transition hover:text-ink">Cancel</a>
                <x-primary-button>Create job posting</x-primary-button>
            </div>
        </form>
    </section>
</x-dashboard-layout>
