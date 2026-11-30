<?php

namespace App\Services\Hiring;

use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CompanyHiringContextService
{
    private const MAX_APPLICATIONS_IN_CONTEXT = 20;

    private const MAX_CV_TEXT_CHARS = 2500;

    private const MAX_ON_DEMAND_EXTRACTIONS = 5;

    public function __construct(
        protected DocumentTextExtractor $extractor,
    ) {
    }

    /**
     * Quick live stats for the UI header badge, scoped strictly to the user's company.
     *
     * @return array{company_name: string, open_jobs: int, total_jobs: int, total_applications: int, scored_applications: int}
     */
    public function summaryMetrics(User $user): array
    {
        $companyId = $user->company_id;
        $company = Company::query()->find($companyId);

        $totalJobs = Job::query()->where('company_id', $companyId)->count();
        $openJobs = Job::query()->where('company_id', $companyId)->where('status', 'open')->count();
        $totalApplications = Application::query()->forCompany($companyId)->count();
        $scoredApplications = Application::query()->forCompany($companyId)->whereNotNull('latest_match_score')->count();

        return [
            'company_name' => $company?->name ?? 'Perusahaan',
            'open_jobs' => $openJobs,
            'total_jobs' => $totalJobs,
            'total_applications' => $totalApplications,
            'scored_applications' => $scoredApplications,
        ];
    }

    /**
     * Build a structured, strictly tenant-isolated JSON snapshot of the company's
     * jobs, applications, AI screenings, answers, and extracted CV texts.
     *
     * @return array<string, mixed>
     */
    public function buildSnapshot(User $user, string $question, ?int $jobId = null): array
    {
        $companyId = $user->company_id;
        $company = Company::query()->findOrFail($companyId);

        $jobsQuery = Job::query()
            ->where('company_id', $companyId)
            ->with(['criteria'])
            ->withCount([
                'applications',
                'applications as scored_applications_count' => fn (Builder $q): Builder => $q->whereNotNull('latest_match_score'),
            ])
            ->when($jobId !== null, fn (Builder $q): Builder => $q->whereKey($jobId))
            ->latest('created_at');

        $jobs = $jobsQuery->get();

        $appBaseQuery = Application::query()
            ->forCompany($companyId)
            ->when($jobId !== null, fn (Builder $q): Builder => $q->where('applications.job_id', $jobId));

        $totalApplications = (clone $appBaseQuery)->count();
        $scoredApplications = (clone $appBaseQuery)->whereNotNull('latest_match_score')->count();

        $statusCounts = (clone $appBaseQuery)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $sourceCounts = (clone $appBaseQuery)
            ->selectRaw('source, count(*) as aggregate')
            ->groupBy('source')
            ->pluck('aggregate', 'source')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $applications = $this->selectRelevantApplications($companyId, $question, $jobId);
        $onDemandCount = 0;

        $applicationRecords = $applications->map(function (Application $application) use (&$onDemandCount): array {
            $screening = $application->latestAiScreening;
            $docs = [];
            $cvText = null;

            foreach ($application->documents as $document) {
                $parsed = $document->parsed_text;

                if ($parsed === null && $document->parsing_status === 'pending' && $onDemandCount < self::MAX_ON_DEMAND_EXTRACTIONS) {
                    $parsed = $this->extractor->extract($document);
                    $onDemandCount++;
                }

                $docs[] = [
                    'jenis' => ApplicationDocument::typeOptions()[$document->type] ?? $document->type,
                    'nama_berkas' => $document->file_name,
                    'status_baca' => $document->parsing_status,
                    'cuplikan_teks' => filled($parsed) ? Str::limit((string) $parsed, self::MAX_CV_TEXT_CHARS) : null,
                ];

                if ($document->type === 'resume' && filled($parsed)) {
                    $cvText = Str::limit((string) $parsed, self::MAX_CV_TEXT_CHARS);
                }
            }

            return [
                'application_id' => $application->id,
                'lowongan' => $application->job?->title,
                'kandidat' => [
                    'nama' => $application->candidate?->full_name,
                    'email' => $application->candidate?->email,
                    'telepon' => $application->candidate?->phone,
                    'linkedin' => $application->candidate?->linkedin_url,
                    'portofolio' => $application->candidate?->portfolio_url,
                ],
                'status' => Application::statusOptions()[$application->status] ?? $application->status,
                'status_kode' => $application->status,
                'sumber' => Application::sourceOptions()[$application->source] ?? $application->source,
                'tanggal_melamar' => $application->submitted_at?->format('Y-m-d H:i'),
                'catatan_hr' => $application->notes,
                'profil_formulir' => $application->candidate_profile,
                'jawaban_pertanyaan' => $application->answers->map(fn ($answer): array => [
                    'pertanyaan' => $answer->question_label,
                    'jawaban' => $answer->displayValue(),
                ])->values()->all(),
                'analisis_ai' => $screening && $screening->status === 'success' ? [
                    'skor' => $screening->match_score,
                    'rekomendasi' => AiScreening::recommendationOptions()[$screening->recommendation ?? ''] ?? $screening->recommendation,
                    'ringkasan' => $screening->summary,
                    'lama_pengalaman_tahun' => $screening->experience_years,
                    'pendidikan_tertinggi' => $screening->education_level,
                    'keahlian_cv' => $screening->candidate_skills,
                    'keahlian_cocok' => $screening->matched_skills,
                    'keahlian_kurang' => $screening->missing_skills,
                    'catatan_risiko' => $screening->risk_flags,
                    'ekstraksi_pengalaman' => data_get($screening->parsed_response, 'extracted.experiences', []),
                    'ekstraksi_pendidikan' => data_get($screening->parsed_response, 'extracted.educations', []),
                    'skor_kriteria' => data_get($screening->parsed_response, 'criteria_scores', []),
                ] : null,
                'teks_cv' => $cvText,
                'dokumen' => $docs,
            ];
        })->values()->all();

        return [
            'perusahaan' => [
                'nama' => $company->name,
                'portal_karier' => $company->subdomainHost(),
            ],
            'filter_lowongan_aktif' => $jobId !== null ? ($jobs->first()?->title ?? "ID #{$jobId}") : 'Semua lowongan',
            'ringkasan_statistik' => [
                'total_lowongan' => $jobs->count(),
                'lowongan_open' => $jobs->where('status', 'open')->count(),
                'lowongan_draft' => $jobs->where('status', 'draft')->count(),
                'lowongan_closed' => $jobs->where('status', 'closed')->count(),
                'total_lamaran' => $totalApplications,
                'lamaran_sudah_dinilai_ai' => $scoredApplications,
                'lamaran_belum_dinilai_ai' => max(0, $totalApplications - $scoredApplications),
                'sebaran_status_lamaran' => $this->mapStatusCounts($statusCounts),
                'sebaran_sumber_lamaran' => $sourceCounts,
            ],
            'daftar_lowongan' => $jobs->map(fn (Job $job): array => [
                'id' => $job->id,
                'judul' => $job->title,
                'departemen' => $job->department,
                'lokasi' => $job->location,
                'status' => $job->status,
                'pengalaman_minimum_tahun' => $job->min_experience_years,
                'keterampilan_wajib' => $job->required_skills,
                'jumlah_lamaran' => $job->applications_count,
                'sudah_dinilai_ai' => $job->scored_applications_count,
                'kriteria_bobot' => array_map(
                    static fn (array $c): array => ['nama' => $c['name'], 'bobot_persen' => $c['normalized_weight']],
                    $job->effectiveCriteria(),
                ),
            ])->values()->all(),
            'catatan_cakupan_pelamar' => $totalApplications > count($applicationRecords)
                ? 'Menampilkan '.count($applicationRecords)." pelamar paling relevan/terbaru dari total {$totalApplications} lamaran. Angka di ringkasan_statistik adalah total akurat seluruh database."
                : "Menampilkan seluruh {$totalApplications} lamaran perusahaan.",
            'daftar_lamaran_detail' => $applicationRecords,
        ];
    }

    /**
     * @return Collection<int, Application>
     */
    protected function selectRelevantApplications(int $companyId, string $question, ?int $jobId): Collection
    {
        $relations = ['candidate', 'job', 'latestAiScreening', 'answers', 'documents'];
        $keywords = $this->extractKeywords($question);

        $matched = collect();

        if ($keywords !== []) {
            $matched = Application::query()
                ->forCompany($companyId)
                ->when($jobId !== null, fn (Builder $q): Builder => $q->where('applications.job_id', $jobId))
                ->where(function (Builder $query) use ($keywords): void {
                    foreach ($keywords as $word) {
                        $like = '%'.addcslashes($word, '%_\\').'%';

                        $query->orWhereHas('candidate', fn (Builder $c): Builder => $c
                            ->where('full_name', 'like', $like)
                            ->orWhere('email', 'like', $like))
                            ->orWhereHas('job', fn (Builder $j): Builder => $j->where('title', 'like', $like))
                            ->orWhereHas('documents', fn (Builder $d): Builder => $d
                                ->where('parsed_text', 'like', $like)
                                ->orWhere('file_name', 'like', $like));
                    }
                })
                ->with($relations)
                ->orderByDesc('latest_match_score')
                ->orderByDesc('submitted_at')
                ->limit(self::MAX_APPLICATIONS_IN_CONTEXT)
                ->get();
        }

        $remaining = self::MAX_APPLICATIONS_IN_CONTEXT - $matched->count();

        if ($remaining <= 0) {
            return $matched;
        }

        $recent = Application::query()
            ->forCompany($companyId)
            ->when($jobId !== null, fn (Builder $q): Builder => $q->where('applications.job_id', $jobId))
            ->when($matched->isNotEmpty(), fn (Builder $q): Builder => $q->whereNotIn('applications.id', $matched->pluck('id')))
            ->with($relations)
            ->orderByDesc('latest_match_score')
            ->orderByDesc('submitted_at')
            ->limit($remaining)
            ->get();

        return $matched->concat($recent)->values();
    }

    /** @return list<string> */
    protected function extractKeywords(string $question): array
    {
        $stopWords = [
            'yang', 'dari', 'untuk', 'dengan', 'pada', 'atau', 'dan', 'ini', 'itu',
            'berapa', 'jumlah', 'siapa', 'bagaimana', 'apa', 'ada', 'bisa', 'tolong',
            'lamaran', 'pelamar', 'kandidat', 'masuk', 'data', 'cv', 'resume', 'daftar',
            'semua', 'saja', 'tentang', 'apakah', 'paling', 'terbaik', 'bandingkan',
            'how', 'many', 'who', 'what', 'the', 'and', 'for', 'with', 'about',
        ];

        $tokens = preg_split('/[^\p{L}\p{N}@._-]+/u', Str::lower($question)) ?: [];

        $filtered = array_values(array_unique(array_filter(
            $tokens,
            static fn (string $token): bool => mb_strlen($token) >= 3 && ! in_array($token, $stopWords, true),
        )));

        return array_slice($filtered, 0, 6);
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    protected function mapStatusCounts(array $counts): array
    {
        $labels = Application::statusOptions();
        $mapped = [];

        foreach ($counts as $status => $count) {
            $label = $labels[$status] ?? $status;
            $mapped["{$label} ({$status})"] = $count;
        }

        return $mapped;
    }
}
