@extends('layouts.portal')

@section('title', 'Karier di '.$company->name.' | Roku')

@section('content')
    <section class="page-width pt-12 pb-12 sm:pt-20 sm:pb-16">
        <div class="max-w-3xl">
            <p class="eyebrow">Karier di {{ $company->name }}</p>
            <h1 class="mt-4 font-serif text-heading font-normal text-balance sm:text-heading-lg">
                {{ filled($company->tagline) ? $company->tagline : 'Bergabung bersama tim '.$company->name.'.' }}
            </h1>
            @if (filled($company->about))
                <p class="mt-6 max-w-2xl text-lg leading-relaxed text-body">{{ $company->about }}</p>
            @endif
            <div class="mt-6 flex flex-wrap items-center gap-3 text-sm text-muted">
                <span>{{ $totalOpenJobs }} posisi terbuka</span>
                <span aria-hidden="true">·</span>
                <span>{{ $company->subdomainHost() }}</span>
            </div>
        </div>
    </section>

    <section class="bg-fog py-12 sm:py-16" aria-labelledby="open-roles-heading">
        <div class="page-width">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="eyebrow">Daftar Lowongan</p>
                    <h2 id="open-roles-heading" class="mt-2 font-serif text-heading font-normal">Temukan peran Anda.</h2>
                </div>
            </div>

            <form method="GET" action="{{ route('company.portal', $company) }}" class="mt-8 grid gap-3 rounded-card bg-surface p-5 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]">
                <div>
                    <label for="portal-search" class="sr-only">Cari posisi</label>
                    <input id="portal-search" name="q" type="search" value="{{ $filters['q'] }}" placeholder="Cari posisi, keahlian, atau kata kunci…"
                        class="auth-input min-h-12 bg-canvas py-2.5 text-sm">
                </div>

                <div>
                    <label for="portal-department" class="sr-only">Departemen</label>
                    <select id="portal-department" name="department" class="auth-input min-h-12 bg-canvas py-2.5 text-sm">
                        <option value="">Semua departemen</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department }}" @selected($filters['department'] === $department)>{{ $department }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="portal-location" class="sr-only">Lokasi</label>
                    <select id="portal-location" name="location" class="auth-input min-h-12 bg-canvas py-2.5 text-sm">
                        <option value="">Semua lokasi</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location }}" @selected($filters['location'] === $location)>{{ $location }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit" class="button-primary min-h-12 w-full px-6 py-2.5 text-sm lg:w-auto">Cari</button>
                    @if ($filters['q'] !== '' || $filters['department'] !== '' || $filters['location'] !== '')
                        <a href="{{ route('company.portal', $company) }}" class="button-ghost min-h-12 px-4 py-2.5 text-sm">Reset</a>
                    @endif
                </div>
            </form>

            @if ($jobs->isEmpty())
                <div class="mt-8 rounded-card bg-surface p-10 text-center">
                    <p class="font-serif text-[26px] font-normal text-ink">
                        {{ $totalOpenJobs === 0 ? 'Belum ada posisi terbuka saat ini.' : 'Tidak ada posisi yang cocok dengan filter Anda.' }}
                    </p>
                    <p class="mt-2 text-sm text-body">
                        {{ $totalOpenJobs === 0 ? 'Silakan kunjungi kembali portal karier '.$company->name.' di lain waktu.' : 'Coba ubah kata kunci atau reset filter pencarian.' }}
                    </p>
                    @if ($totalOpenJobs > 0)
                        <a href="{{ route('company.portal', $company) }}" class="button-ghost mt-6">Lihat semua lowongan</a>
                    @endif
                </div>
            @else
                <div class="mt-8 flex flex-col gap-4">
                    @foreach ($jobs as $job)
                        <article class="flex flex-col justify-between gap-6 rounded-card border border-hairline bg-elevated p-6 transition-colors hover:border-ink/25 sm:p-8 lg:flex-row lg:items-center">
                            <div class="min-w-0 flex-1">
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
                                    @if ($job->min_experience_years !== null)
                                        @if (filled($job->department) || filled($job->location))
                                            <span aria-hidden="true">·</span>
                                        @endif
                                        <span>Min. {{ $job->min_experience_years }} tahun pengalaman</span>
                                    @endif
                                </div>

                                <h3 class="mt-2 font-serif text-[26px] leading-[1.2] font-normal tracking-[-0.01em] text-ink">
                                    <a href="{{ route('company.jobs.show', ['company' => $company, 'job' => $job]) }}" class="underline-offset-4 hover:underline">
                                        {{ $job->title }}
                                    </a>
                                </h3>

                                <p class="mt-3 line-clamp-2 max-w-2xl text-sm leading-relaxed text-body">
                                    {{ $job->description }}
                                </p>

                                @if (is_array($job->required_skills) && $job->required_skills !== [])
                                    <div class="mt-4 flex flex-wrap gap-2">
                                        @foreach (array_slice($job->required_skills, 0, 5) as $skill)
                                            <span class="mini-tag">{{ $skill }}</span>
                                        @endforeach
                                        @if (count($job->required_skills) > 5)
                                            <span class="mini-tag">+{{ count($job->required_skills) - 5 }} lainnya</span>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-3">
                                <a href="{{ route('company.jobs.show', ['company' => $company, 'job' => $job]) }}" class="button-ghost">
                                    Detail posisi
                                </a>
                                <a href="{{ route('company.jobs.apply', ['company' => $company, 'job' => $job]) }}" class="button-primary">
                                    Lamar <span aria-hidden="true">→</span>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($jobs->hasPages())
                    <div class="mt-8">
                        {{ $jobs->links() }}
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
