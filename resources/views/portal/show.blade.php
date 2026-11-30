@extends('layouts.portal')

@section('title', $job->title.' — '.$company->name.' | Roku')

@section('content')
    <div class="page-width py-10 sm:py-16">
        <a href="{{ route('company.portal', $company) }}" class="text-link text-body hover:text-ink">
            <span aria-hidden="true">←</span> Semua posisi di {{ $company->name }}
        </a>

        <header class="mt-6 flex flex-col justify-between gap-6 border-b border-hairline pb-8 lg:flex-row lg:items-end">
            <div class="max-w-3xl">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                    @if (filled($job->department))
                        <span>{{ $job->department }}</span>
                    @endif
                    @if (filled($job->department) && filled($job->location))
                        <span aria-hidden="true">·</span>
                    @endif
                    @if (filled($job->location))
                        <span>{{ $job->location }}</span>
                    @endif
                </div>
                <h1 class="mt-3 break-words font-serif text-heading font-normal text-balance sm:text-heading-lg">{{ $job->title }}</h1>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-3">
                <a href="{{ route('company.jobs.apply', ['company' => $company, 'job' => $job]) }}" class="button-primary">
                    Lamar posisi ini <span aria-hidden="true">→</span>
                </a>
            </div>
        </header>

        <div class="mt-10 grid gap-10 lg:grid-cols-[2fr_1fr] lg:items-start">
            <div class="flex min-w-0 flex-col gap-8">
                <section aria-labelledby="job-description-heading">
                    <h2 id="job-description-heading" class="font-serif text-[28px] font-normal text-ink">Tentang posisi ini</h2>
                    <div class="mt-4 whitespace-pre-line text-base leading-relaxed text-body">{{ $job->description }}</div>
                </section>

                @if (filled($job->requirements))
                    <section aria-labelledby="job-requirements-heading">
                        <h2 id="job-requirements-heading" class="font-serif text-[28px] font-normal text-ink">Persyaratan</h2>
                        <div class="mt-4 whitespace-pre-line text-base leading-relaxed text-body">{{ $job->requirements }}</div>
                    </section>
                @endif

                @if (is_array($job->required_skills) && $job->required_skills !== [])
                    <section aria-labelledby="job-skills-heading">
                        <h2 id="job-skills-heading" class="font-serif text-[28px] font-normal text-ink">Keterampilan utama</h2>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ($job->required_skills as $skill)
                                <span class="mini-tag text-xs">{{ $skill }}</span>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if (is_array($job->nice_to_have) && $job->nice_to_have !== [])
                    <section aria-labelledby="job-nice-to-have-heading">
                        <h2 id="job-nice-to-have-heading" class="font-serif text-[28px] font-normal text-ink">Nilai tambah</h2>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ($job->nice_to_have as $skill)
                                <span class="mini-tag text-xs">{{ $skill }}</span>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>

            <aside class="rounded-card bg-surface p-6 sm:p-8 lg:sticky lg:top-8">
                <p class="eyebrow">Ringkasan Posisi</p>
                <dl class="mt-5 flex flex-col gap-4 text-sm">
                    <div class="flex justify-between gap-4 border-b border-hairline pb-3">
                        <dt class="text-muted">Perusahaan</dt>
                        <dd class="text-right font-medium text-ink">{{ $company->name }}</dd>
                    </div>
                    @if (filled($job->department))
                        <div class="flex justify-between gap-4 border-b border-hairline pb-3">
                            <dt class="text-muted">Departemen</dt>
                            <dd class="text-right font-medium text-ink">{{ $job->department }}</dd>
                        </div>
                    @endif
                    @if (filled($job->location))
                        <div class="flex justify-between gap-4 border-b border-hairline pb-3">
                            <dt class="text-muted">Lokasi</dt>
                            <dd class="text-right font-medium text-ink">{{ $job->location }}</dd>
                        </div>
                    @endif
                    @if ($job->min_experience_years !== null)
                        <div class="flex justify-between gap-4 border-b border-hairline pb-3">
                            <dt class="text-muted">Pengalaman minimum</dt>
                            <dd class="text-right font-medium text-ink">{{ $job->min_experience_years }} tahun</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">Tahapan formulir</dt>
                        <dd class="text-right font-medium text-ink">{{ $job->questions_count > 0 ? '4 langkah' : '3 langkah' }}</dd>
                    </div>
                </dl>

                <a href="{{ route('company.jobs.apply', ['company' => $company, 'job' => $job]) }}" class="button-primary mt-8 w-full">
                    Lamar sekarang <span aria-hidden="true">→</span>
                </a>
                <p class="mt-3 text-center text-xs text-muted">Tidak perlu membuat akun untuk melamar.</p>
            </aside>
        </div>
    </div>
@endsection
