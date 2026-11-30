@extends('layouts.application')

@section('title', e($job->title.' — '.$job->company->name.' | Roku'))

@php
    $questions = $job->questions;
    $hasQuestions = $questions->isNotEmpty();
    $reviewStepNumber = $hasQuestions ? 4 : 3;

    $steps = [
        1 => 'Informasi Pribadi',
        2 => 'Pengalaman & CV',
    ];

    if ($hasQuestions) {
        $steps[3] = 'Pertanyaan Lamaran';
    }

    $steps[$reviewStepNumber] = 'Tinjau & Kirim';

    $errorKeys = $errors->keys();
    $initialStep = 1;

    if ($errorKeys !== []) {
        $step1Fields = ['full_name', 'email', 'phone', 'current_location', 'headline'];
        $hasStep1Error = collect($errorKeys)->contains(fn (string $key): bool => in_array($key, $step1Fields, true));
        $hasStep2Error = collect($errorKeys)->contains(fn (string $key): bool => in_array($key, ['resume', 'linkedin_url', 'portfolio_url', 'cover_letter'], true)
            || str_starts_with($key, 'work_experiences')
            || str_starts_with($key, 'educations')
            || str_starts_with($key, 'additional_documents'));
        $hasStep3Error = $hasQuestions && collect($errorKeys)->contains(fn (string $key): bool => str_starts_with($key, 'answers'));

        $initialStep = match (true) {
            $hasStep1Error => 1,
            $hasStep2Error => 2,
            $hasStep3Error => 3,
            default => $reviewStepNumber,
        };
    }

    $oldWorkExperiences = old('work_experiences', []);
    $oldWorkExperiences = is_array($oldWorkExperiences) ? array_values($oldWorkExperiences) : [];

    $oldEducations = old('educations', []);
    $oldEducations = is_array($oldEducations) ? array_values($oldEducations) : [];
@endphp

@section('content')
    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 px-6 py-10 sm:py-16">
        <header class="flex flex-col gap-3">
            @if ($portalCompany)
                <div class="mb-1">
                    <a href="{{ route('company.jobs.show', ['company' => $portalCompany, 'job' => $job]) }}" class="text-link py-1 text-body hover:text-ink">
                        <span aria-hidden="true">←</span> Lihat detail posisi di {{ $portalCompany->name }}
                    </a>
                </div>
            @endif
            <p class="eyebrow">{{ $job->company->name }}</p>
            <h1 class="break-words font-serif text-heading font-normal">{{ $job->title }}</h1>
            @if (filled($job->department) || filled($job->location))
                <p class="text-sm text-muted">
                    {{ collect([$job->department, $job->location])->filter()->implode(' · ') }}
                </p>
            @endif
        </header>

        <section class="min-w-0 rounded-card border border-hairline bg-elevated p-6 sm:p-8" aria-labelledby="application-heading">
            @if (session('application_submitted'))
                <div class="flex flex-col items-start gap-5" role="status">
                    <span class="icon-bubble"><x-roku-icon name="check" /></span>
                    <h2 id="application-heading" class="font-serif text-heading font-normal">Lamaran terkirim.</h2>
                    <p class="leading-relaxed text-body">Terima kasih. Tim {{ $job->company->name }} telah menerima lamaran Anda untuk posisi {{ $job->title }}.</p>
                    @if ($portalCompany)
                        <a href="{{ route('company.portal', $portalCompany) }}" class="button-ghost mt-2">
                            Lihat lowongan lain di {{ $portalCompany->name }}
                        </a>
                    @endif
                </div>
            @else
                <div class="mb-8 border-b border-hairline pb-6">
                    <ol class="grid gap-3 {{ $hasQuestions ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }}" data-wizard-stepper>
                        @foreach ($steps as $number => $label)
                            <li class="wizard-step-item flex items-center gap-3 rounded-2xl border border-hairline px-3.5 py-3 text-left transition-colors {{ $number === $initialStep ? 'is-active' : '' }}"
                                data-wizard-indicator="{{ $number }}">
                                <span class="wizard-step-badge flex size-7 shrink-0 items-center justify-center rounded-full border border-hairline text-xs font-medium">
                                    {{ $number }}
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-[11px] tracking-[0.06em] text-muted uppercase">Langkah {{ $number }}</span>
                                    <span class="block truncate text-xs font-medium text-ink">{{ $label }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                </div>

                <h2 id="application-heading" class="font-serif text-heading font-normal">Mari berkenalan.</h2>
                <p class="mt-3 leading-relaxed text-body">Lengkapi lamaran Anda secara bertahap. Kolom bertanda * wajib diisi.</p>

                @if ($errors->any())
                    <div class="mt-6 rounded-2xl bg-surface p-4 text-sm" role="alert">Lamaran belum terkirim. Periksa kembali kolom yang ditandai. Silakan pilih ulang berkas CV Anda.</div>
                @endif

                <form method="POST" action="{{ $formAction }}" enctype="multipart/form-data" class="mt-8 flex flex-col gap-6"
                    data-application-wizard
                    data-initial-step="{{ $initialStep }}"
                    data-total-steps="{{ $reviewStepNumber }}"
                    data-has-questions="{{ $hasQuestions ? '1' : '0' }}">
                    @csrf

                    {{-- Step 1: My Information --}}
                    <div data-wizard-step="1" class="flex flex-col gap-5">
                        <div class="border-b border-hairline pb-3">
                            <p class="eyebrow">Langkah 1 dari {{ $reviewStepNumber }}</p>
                            <h3 class="mt-1 font-serif text-[26px] font-normal text-ink">Informasi Pribadi</h3>
                        </div>

                        <x-application-input name="full_name" label="Nama lengkap" autocomplete="name" required maxlength="255" />

                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-application-input name="email" label="Email" type="email" autocomplete="email" required maxlength="255" />
                            <x-application-input name="phone" label="Nomor telepon" type="tel" autocomplete="tel" required maxlength="50" />
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-application-input name="current_location" label="Domisili / Kota (opsional)" placeholder="Contoh: Surabaya, Indonesia" maxlength="150" />
                            <x-application-input name="headline" label="Peran saat ini / Headline (opsional)" placeholder="Contoh: Backend Engineer · Laravel" maxlength="255" />
                        </div>

                        <div class="mt-2 flex justify-end">
                            <button type="button" class="button-primary" data-wizard-next>
                                Lanjut ke Pengalaman & CV <span aria-hidden="true">→</span>
                            </button>
                        </div>
                    </div>

                    {{-- Step 2: My Experience & Resume --}}
                    <div data-wizard-step="2" class="flex flex-col gap-6">
                        <div class="border-b border-hairline pb-3">
                            <p class="eyebrow">Langkah 2 dari {{ $reviewStepNumber }}</p>
                            <h3 class="mt-1 font-serif text-[26px] font-normal text-ink">Pengalaman & Dokumen</h3>
                        </div>

                        <div class="rounded-2xl border border-hairline bg-fog p-5">
                            <label for="application-resume" class="mb-2 block text-sm font-medium">CV / Resume <span aria-hidden="true">*</span></label>
                            <input id="application-resume" name="resume" type="file" required accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                class="auth-input bg-canvas file:mr-4 file:rounded-full file:border-0 file:bg-surface file:px-4 file:py-2 file:text-sm file:text-ink"
                                data-file-input="resume"
                                aria-describedby="application-resume-help" aria-invalid="{{ $errors->has('resume') ? 'true' : 'false' }}">
                            <p class="mt-2 hidden text-xs font-medium text-ink" data-file-preview="resume"></p>
                            <div id="application-resume-help" class="mt-2 text-sm text-muted">
                                @error('resume')<p role="alert">{{ $message }}</p>@else<p>PDF atau DOCX, maksimal 5 MB. Berkas disimpan secara privat.</p>@enderror
                            </div>
                        </div>

                        {{-- Additional Supporting Documents Repeater --}}
                        <div class="flex flex-col gap-3 rounded-2xl border border-hairline p-5" data-repeater="additional_documents" data-repeater-max="5">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-medium text-ink">Dokumen pendukung lainnya <span class="font-normal text-muted">(opsional)</span></h4>
                                    <p class="mt-0.5 text-xs text-muted">Unggah Transkrip Nilai, Ijazah, Sertifikat, Portofolio, atau berkas pendukung lainnya (maks. 5 berkas).</p>
                                </div>
                                <button type="button" class="button-ghost min-h-10 px-4 py-1.5 text-xs" data-repeater-add>
                                    + Tambah dokumen
                                </button>
                            </div>

                            <div class="flex flex-col gap-4" data-repeater-list></div>

                            @if ($errors->has('additional_documents') || collect($errors->keys())->contains(fn (string $k): bool => str_starts_with($k, 'additional_documents.')))
                                <p class="text-sm text-body" role="alert">Periksa kembali berkas dokumen pendukung Anda (PDF, DOCX, PNG, atau JPG maksimal 5 MB) dan pilih ulang berkasnya.</p>
                            @endif

                            <template data-repeater-template>
                                <div class="rounded-2xl bg-surface p-4" data-repeater-item>
                                    <div class="mb-3 flex items-center justify-between gap-2">
                                        <span class="text-xs font-medium text-muted">Dokumen #<span data-repeater-number>1</span></span>
                                        <button type="button" class="text-xs text-body underline-offset-4 hover:text-ink hover:underline" data-repeater-remove>Hapus</button>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium">Jenis dokumen *</label>
                                            <select data-field="type" required class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                                @foreach (\App\Models\ApplicationDocument::supportingTypeOptions() as $typeKey => $typeLabel)
                                                    <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium">Nama / Keterangan (opsional)</label>
                                            <input type="text" data-field="label" maxlength="120" placeholder="Contoh: Transkrip Nilai S1" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="mb-1.5 block text-xs font-medium">Berkas *</label>
                                            <input type="file" data-field="file" required
                                                accept=".pdf,.docx,.png,.jpg,.jpeg,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/png,image/jpeg"
                                                class="auth-input min-h-11 bg-canvas py-2 text-sm file:mr-3 file:rounded-full file:border-0 file:bg-surface file:px-3 file:py-1 file:text-xs file:text-ink">
                                            <p class="mt-1.5 text-xs text-muted">PDF, DOCX, PNG, atau JPG, maksimal 5 MB.</p>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Work Experience Repeater --}}
                        <div class="flex flex-col gap-3 rounded-2xl border border-hairline p-5" data-repeater="work_experiences">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-medium text-ink">Pengalaman kerja <span class="font-normal text-muted">(opsional)</span></h4>
                                    <p class="mt-0.5 text-xs text-muted">Tambahkan riwayat pekerjaan relevan seperti di Workday.</p>
                                </div>
                                <button type="button" class="button-ghost min-h-10 px-4 py-1.5 text-xs" data-repeater-add>
                                    + Tambah pengalaman
                                </button>
                            </div>

                            <div class="flex flex-col gap-4" data-repeater-list>
                                @foreach ($oldWorkExperiences as $idx => $exp)
                                    <div class="rounded-2xl bg-surface p-4" data-repeater-item>
                                        <div class="mb-3 flex items-center justify-between gap-2">
                                            <span class="text-xs font-medium text-muted">Pengalaman #<span data-repeater-number>{{ $idx + 1 }}</span></span>
                                            <button type="button" class="text-xs text-body underline-offset-4 hover:text-ink hover:underline" data-repeater-remove>Hapus</button>
                                        </div>
                                        <div class="grid gap-3 sm:grid-cols-2">
                                            <div>
                                                <label class="mb-1.5 block text-xs font-medium">Posisi *</label>
                                                <input type="text" name="work_experiences[{{ $idx }}][title]" value="{{ is_string($exp['title'] ?? null) ? $exp['title'] : '' }}" maxlength="150" placeholder="Contoh: Software Engineer" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                            </div>
                                            <div>
                                                <label class="mb-1.5 block text-xs font-medium">Perusahaan *</label>
                                                <input type="text" name="work_experiences[{{ $idx }}][company]" value="{{ is_string($exp['company'] ?? null) ? $exp['company'] : '' }}" maxlength="150" placeholder="Contoh: PT Teknologi Nusantara" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                            </div>
                                            <div class="sm:col-span-2">
                                                <label class="mb-1.5 block text-xs font-medium">Periode</label>
                                                <input type="text" name="work_experiences[{{ $idx }}][period]" value="{{ is_string($exp['period'] ?? null) ? $exp['period'] : '' }}" maxlength="100" placeholder="Contoh: Jan 2023 – Sekarang" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                            </div>
                                            <div class="sm:col-span-2">
                                                <label class="mb-1.5 block text-xs font-medium">Deskripsi singkat</label>
                                                <textarea name="work_experiences[{{ $idx }}][description]" rows="2" maxlength="1500" placeholder="Tanggung jawab utama atau pencapaian penting…" class="auth-input bg-canvas py-2 text-sm">{{ is_string($exp['description'] ?? null) ? $exp['description'] : '' }}</textarea>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <template data-repeater-template>
                                <div class="rounded-2xl bg-surface p-4" data-repeater-item>
                                    <div class="mb-3 flex items-center justify-between gap-2">
                                        <span class="text-xs font-medium text-muted">Pengalaman #<span data-repeater-number>1</span></span>
                                        <button type="button" class="text-xs text-body underline-offset-4 hover:text-ink hover:underline" data-repeater-remove>Hapus</button>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium">Posisi *</label>
                                            <input type="text" data-field="title" maxlength="150" placeholder="Contoh: Software Engineer" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium">Perusahaan *</label>
                                            <input type="text" data-field="company" maxlength="150" placeholder="Contoh: PT Teknologi Nusantara" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="mb-1.5 block text-xs font-medium">Periode</label>
                                            <input type="text" data-field="period" maxlength="100" placeholder="Contoh: Jan 2023 – Sekarang" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="mb-1.5 block text-xs font-medium">Deskripsi singkat</label>
                                            <textarea data-field="description" rows="2" maxlength="1500" placeholder="Tanggung jawab utama atau pencapaian penting…" class="auth-input bg-canvas py-2 text-sm"></textarea>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Education Repeater --}}
                        <div class="flex flex-col gap-3 rounded-2xl border border-hairline p-5" data-repeater="educations">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-medium text-ink">Pendidikan <span class="font-normal text-muted">(opsional)</span></h4>
                                    <p class="mt-0.5 text-xs text-muted">Tambahkan latar belakang pendidikan terakhir Anda.</p>
                                </div>
                                <button type="button" class="button-ghost min-h-10 px-4 py-1.5 text-xs" data-repeater-add>
                                    + Tambah pendidikan
                                </button>
                            </div>

                            <div class="flex flex-col gap-4" data-repeater-list>
                                @foreach ($oldEducations as $idx => $edu)
                                    <div class="rounded-2xl bg-surface p-4" data-repeater-item>
                                        <div class="mb-3 flex items-center justify-between gap-2">
                                            <span class="text-xs font-medium text-muted">Pendidikan #<span data-repeater-number>{{ $idx + 1 }}</span></span>
                                            <button type="button" class="text-xs text-body underline-offset-4 hover:text-ink hover:underline" data-repeater-remove>Hapus</button>
                                        </div>
                                        <div class="grid gap-3 sm:grid-cols-3">
                                            <div class="sm:col-span-2">
                                                <label class="mb-1.5 block text-xs font-medium">Institusi *</label>
                                                <input type="text" name="educations[{{ $idx }}][institution]" value="{{ is_string($edu['institution'] ?? null) ? $edu['institution'] : '' }}" maxlength="150" placeholder="Contoh: Institut Teknologi Sepuluh Nopember" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                            </div>
                                            <div>
                                                <label class="mb-1.5 block text-xs font-medium">Tahun lulus</label>
                                                <input type="text" name="educations[{{ $idx }}][graduation_year]" value="{{ is_string($edu['graduation_year'] ?? null) ? $edu['graduation_year'] : '' }}" maxlength="20" placeholder="2026" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                            </div>
                                            <div class="sm:col-span-3">
                                                <label class="mb-1.5 block text-xs font-medium">Gelar / Jurusan</label>
                                                <input type="text" name="educations[{{ $idx }}][degree]" value="{{ is_string($edu['degree'] ?? null) ? $edu['degree'] : '' }}" maxlength="150" placeholder="Contoh: S1 Teknik Informatika" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <template data-repeater-template>
                                <div class="rounded-2xl bg-surface p-4" data-repeater-item>
                                    <div class="mb-3 flex items-center justify-between gap-2">
                                        <span class="text-xs font-medium text-muted">Pendidikan #<span data-repeater-number>1</span></span>
                                        <button type="button" class="text-xs text-body underline-offset-4 hover:text-ink hover:underline" data-repeater-remove>Hapus</button>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-3">
                                        <div class="sm:col-span-2">
                                            <label class="mb-1.5 block text-xs font-medium">Institusi *</label>
                                            <input type="text" data-field="institution" maxlength="150" placeholder="Contoh: Institut Teknologi Sepuluh Nopember" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium">Tahun lulus</label>
                                            <input type="text" data-field="graduation_year" maxlength="20" placeholder="2026" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-3">
                                            <label class="mb-1.5 block text-xs font-medium">Gelar / Jurusan</label>
                                            <input type="text" data-field="degree" maxlength="150" placeholder="Contoh: S1 Teknik Informatika" class="auth-input min-h-11 bg-canvas py-2 text-sm">
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-application-input name="linkedin_url" label="LinkedIn (opsional)" type="url" placeholder="https://linkedin.com/in/..." maxlength="255" />
                            <x-application-input name="portfolio_url" label="Portofolio (opsional)" type="url" placeholder="https://..." maxlength="255" />
                        </div>

                        <div>
                            <label for="application-cover-letter" class="mb-2 block text-sm font-medium">Cover letter (opsional)</label>
                            <textarea id="application-cover-letter" name="cover_letter" rows="5" maxlength="10000" class="auth-input" placeholder="Mengapa Anda tertarik dengan posisi ini?"
                                aria-invalid="{{ $errors->has('cover_letter') ? 'true' : 'false' }}"
                                @error('cover_letter') aria-describedby="application-cover-letter-error" @enderror>{{ is_string(old('cover_letter')) ? old('cover_letter') : '' }}</textarea>
                            @error('cover_letter')<p id="application-cover-letter-error" class="mt-2 text-sm text-body" role="alert">{{ $message }}</p>@enderror
                        </div>

                        <div class="mt-2 flex flex-wrap justify-between gap-3">
                            <button type="button" class="button-ghost" data-wizard-prev>
                                <span aria-hidden="true">←</span> Kembali
                            </button>
                            <button type="button" class="button-primary" data-wizard-next>
                                {{ $hasQuestions ? 'Lanjut ke Pertanyaan Lamaran' : 'Lanjut ke Tinjau & Kirim' }} <span aria-hidden="true">→</span>
                            </button>
                        </div>
                    </div>

                    {{-- Step 3: Custom Application Questions (Dynamic per job) --}}
                    @if ($hasQuestions)
                        <div data-wizard-step="3" class="flex flex-col gap-5">
                            <div class="border-b border-hairline pb-3">
                                <p class="eyebrow">Langkah 3 dari {{ $reviewStepNumber }}</p>
                                <h3 class="mt-1 font-serif text-[26px] font-normal text-ink">Pertanyaan Lamaran</h3>
                                <p class="mt-1 text-sm text-body">Pertanyaan khusus dari {{ $job->company->name }} untuk posisi ini.</p>
                            </div>

                            @foreach ($questions as $question)
                                @php
                                    $inputId = 'question-'.$question->id;
                                    $errorKey = 'answers.'.$question->id;
                                    $oldAnswer = old($errorKey);
                                    $options = $question->normalizedOptions();
                                @endphp

                                <div class="flex flex-col gap-2" data-custom-question data-question-id="{{ $question->id }}" data-question-label="{{ $question->label }}" data-question-type="{{ $question->type }}">
                                    @if (in_array($question->type, ['radio', 'checkbox', 'yes_no'], true))
                                        <fieldset @if ($question->type === 'checkbox' && $question->is_required) data-required-checkbox-group @endif>
                                            <legend class="mb-2 block text-sm font-medium text-ink">
                                                {{ $question->label }} @if ($question->is_required)<span aria-hidden="true">*</span>@endif
                                            </legend>

                                            @if ($question->type === 'yes_no')
                                                <div class="grid gap-3 sm:grid-cols-2">
                                                    @foreach (['yes' => 'Ya', 'no' => 'Tidak'] as $val => $text)
                                                        <label class="auth-company-option items-center">
                                                            <input type="radio" name="answers[{{ $question->id }}]" value="{{ $val }}"
                                                                @checked($oldAnswer === $val) @required($question->is_required)
                                                                class="size-4 accent-ink">
                                                            <span class="text-sm font-medium">{{ $text }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @elseif ($question->type === 'radio')
                                                <div class="flex flex-col gap-2">
                                                    @foreach ($options as $option)
                                                        <label class="auth-company-option items-center py-3">
                                                            <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option }}"
                                                                @checked($oldAnswer === $option) @required($question->is_required)
                                                                class="size-4 accent-ink">
                                                            <span class="text-sm">{{ $option }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @else
                                                @php $selectedList = is_array($oldAnswer) ? $oldAnswer : []; @endphp
                                                <div class="flex flex-col gap-2">
                                                    @foreach ($options as $option)
                                                        <label class="auth-company-option items-center py-3">
                                                            <input type="checkbox" name="answers[{{ $question->id }}][]" value="{{ $option }}"
                                                                @checked(in_array($option, $selectedList, true))
                                                                class="size-4 accent-ink">
                                                            <span class="text-sm">{{ $option }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </fieldset>
                                    @else
                                        <label for="{{ $inputId }}" class="block text-sm font-medium text-ink">
                                            {{ $question->label }} @if ($question->is_required)<span aria-hidden="true">*</span>@endif
                                        </label>

                                        @if ($question->type === 'textarea')
                                            <textarea id="{{ $inputId }}" name="answers[{{ $question->id }}]" rows="4" maxlength="5000"
                                                placeholder="{{ $question->placeholder ?? '' }}" @required($question->is_required)
                                                class="auth-input {{ $errors->has($errorKey) ? 'auth-input-invalid' : '' }}"
                                                aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}">{{ is_string($oldAnswer) ? $oldAnswer : '' }}</textarea>
                                        @elseif ($question->type === 'select')
                                            <select id="{{ $inputId }}" name="answers[{{ $question->id }}]" @required($question->is_required)
                                                class="auth-input {{ $errors->has($errorKey) ? 'auth-input-invalid' : '' }}"
                                                aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}">
                                                <option value="">Pilih salah satu…</option>
                                                @foreach ($options as $option)
                                                    <option value="{{ $option }}" @selected($oldAnswer === $option)>{{ $option }}</option>
                                                @endforeach
                                            </select>
                                        @elseif ($question->type === 'file')
                                            <input id="{{ $inputId }}" name="answers[{{ $question->id }}]" type="file"
                                                @required($question->is_required)
                                                accept=".pdf,.docx,.png,.jpg,.jpeg,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/png,image/jpeg"
                                                data-file-input="question-{{ $question->id }}"
                                                class="auth-input file:mr-4 file:rounded-full file:border-0 file:bg-surface file:px-4 file:py-2 file:text-sm file:text-ink {{ $errors->has($errorKey) ? 'auth-input-invalid' : '' }}"
                                                aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}">
                                            <p class="hidden text-xs font-medium text-ink" data-file-preview="question-{{ $question->id }}"></p>
                                            <p class="text-xs text-muted">PDF, DOCX, PNG, atau JPG, maksimal 5 MB.</p>
                                        @else
                                            @php
                                                $htmlType = match ($question->type) {
                                                    'number' => 'number',
                                                    'email' => 'email',
                                                    'url' => 'url',
                                                    'date' => 'date',
                                                    default => 'text',
                                                };
                                            @endphp
                                            <input id="{{ $inputId }}" name="answers[{{ $question->id }}]" type="{{ $htmlType }}"
                                                @if ($htmlType === 'number') step="any" @endif
                                                value="{{ is_string($oldAnswer) || is_numeric($oldAnswer) ? $oldAnswer : '' }}"
                                                placeholder="{{ $question->placeholder ?? '' }}"
                                                @required($question->is_required)
                                                class="auth-input {{ $errors->has($errorKey) ? 'auth-input-invalid' : '' }}"
                                                aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}">
                                        @endif
                                    @endif

                                    @if (filled($question->help_text))
                                        <p class="text-xs leading-relaxed text-muted">{{ $question->help_text }}</p>
                                    @endif

                                    @error($errorKey)
                                        <p class="text-sm text-body" role="alert">{{ $message }}</p>
                                    @enderror
                                    @error($errorKey.'.*')
                                        <p class="text-sm text-body" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach

                            <div class="mt-2 flex flex-wrap justify-between gap-3">
                                <button type="button" class="button-ghost" data-wizard-prev>
                                    <span aria-hidden="true">←</span> Kembali
                                </button>
                                <button type="button" class="button-primary" data-wizard-next>
                                    Lanjut ke Tinjau & Kirim <span aria-hidden="true">→</span>
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- Final Step: Review & Submit --}}
                    <div data-wizard-step="{{ $reviewStepNumber }}" class="flex flex-col gap-6">
                        <div class="border-b border-hairline pb-3">
                            <p class="eyebrow">Langkah {{ $reviewStepNumber }} dari {{ $reviewStepNumber }}</p>
                            <h3 class="mt-1 font-serif text-[26px] font-normal text-ink">Tinjau & Kirim Lamaran</h3>
                            <p class="mt-1 text-sm text-body">Periksa kembali data Anda sebelum dikirim ke {{ $job->company->name }}.</p>
                        </div>

                        <div class="flex flex-col gap-4" data-wizard-summary></div>

                        <div class="rounded-2xl bg-surface p-5">
                            <label for="application-consent" class="flex items-start gap-3 text-sm leading-relaxed text-body">
                                <input id="application-consent" name="consent" type="checkbox" value="1" required @checked(old('consent') === '1') class="mt-1 size-4 shrink-0 accent-ink"
                                    aria-invalid="{{ $errors->has('consent') ? 'true' : 'false' }}"
                                    @error('consent') aria-describedby="application-consent-error" @enderror>
                                <span>Saya menyetujui pemrosesan data pribadi dan dokumen lamaran oleh {{ $job->company->name }} untuk proses rekrutmen posisi ini. *</span>
                            </label>
                            @error('consent')<p id="application-consent-error" class="mt-2 text-sm text-body" role="alert">{{ $message }}</p>@enderror
                        </div>

                        <div class="flex flex-wrap justify-between gap-3">
                            <button type="button" class="button-ghost" data-wizard-prev>
                                <span aria-hidden="true">←</span> Kembali
                            </button>
                            <button type="submit" class="button-primary flex-1 sm:flex-none">
                                Kirim lamaran <span aria-hidden="true">→</span>
                            </button>
                        </div>
                    </div>
                </form>
            @endif
        </section>
    </div>
@endsection
