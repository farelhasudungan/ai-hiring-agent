<?php

use App\Filament\Resources\Applications\Pages\ViewApplication;
use App\Filament\Resources\Jobs\Pages\CreateJob;
use App\Filament\Resources\Jobs\Pages\ViewJob;
use App\Filament\Resources\Jobs\RelationManagers\ApplicationsRelationManager;
use App\Models\AiScreening;
use App\Models\Application;
use App\Models\Job;
use App\Models\JobCriterion;
use App\Models\User;
use App\Services\Hiring\ApplicationScreeningService;
use App\Services\Hiring\DocumentTextExtractor;
use App\Services\Llm\Exceptions\LlmException;
use App\Services\Llm\LlmClientInterface;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.env' => 'local']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function buildSamplePdfBytes(string $text): string
{
    $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    $stream = gzcompress("BT /F1 12 Tf 72 720 Td ({$escaped}) Tj ET");

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n{$stream}\nendstream\nendobj\n%%EOF";
}

function buildSampleDocxBytes(array $paragraphs): string
{
    $tempPath = tempnam(sys_get_temp_dir(), 'test_docx_');
    $zip = new ZipArchive();
    $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $body = implode('', array_map(
        static fn (string $p): string => '<w:p><w:r><w:t>'.htmlspecialchars($p, ENT_XML1).'</w:t></w:r></w:p>',
        $paragraphs,
    ));

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'
        .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        ."<w:body>{$body}</w:body></w:document>";

    $zip->addFromString('word/document.xml', $xml);
    $zip->close();

    $bytes = file_get_contents($tempPath);
    @unlink($tempPath);

    return (string) $bytes;
}

test('document text extractor reads text from compressed PDF and DOCX resumes', function () {
    Storage::fake('r2');

    $application = Application::factory()->create();

    $pdfPath = "applications/{$application->company_id}/{$application->id}/cv.pdf";
    Storage::disk('r2')->put($pdfPath, buildSamplePdfBytes('Nadia Putri - Backend Engineer PHP Laravel 4 tahun'));

    $pdfDoc = $application->documents()->create([
        'type' => 'resume',
        'file_name' => 'cv.pdf',
        'file_path' => $pdfPath,
        'mime_type' => 'application/pdf',
        'size_bytes' => 1024,
        'parsing_status' => 'pending',
    ]);

    $docxPath = "applications/{$application->company_id}/{$application->id}/cv.docx";
    Storage::disk('r2')->put($docxPath, buildSampleDocxBytes([
        'Raka Pratama',
        'Pengalaman: Senior Backend Engineer di PT Nusantara (2022 - 2026)',
        'Pendidikan: S1 Teknik Informatika ITS',
    ]));

    $docxDoc = $application->documents()->create([
        'type' => 'transcript',
        'file_name' => 'cv.docx',
        'file_path' => $docxPath,
        'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'size_bytes' => 2048,
        'parsing_status' => 'pending',
    ]);

    $extractor = app(DocumentTextExtractor::class);

    $pdfText = $extractor->extract($pdfDoc);
    $docxText = $extractor->extract($docxDoc);

    expect($pdfText)->toContain('Nadia Putri - Backend Engineer PHP Laravel 4 tahun');
    expect($pdfDoc->fresh()->parsing_status)->toBe('success');
    expect($docxText)->toContain('Senior Backend Engineer di PT Nusantara');
    expect($docxText)->toContain('S1 Teknik Informatika ITS');
    expect($docxDoc->fresh()->parsing_status)->toBe('success');
});

test('document text extractor decodes Identity-H CIDFont PDFs using ToUnicode CMaps', function () {
    $cmap = implode("\n", [
        '/CIDInit /ProcSet findresource begin',
        '12 dict begin',
        'begincmap',
        '1 begincodespacerange',
        '<0000> <FFFF>',
        'endcodespacerange',
        '6 beginbfchar',
        '<01A5> <0046>',
        '<01F8> <0041>',
        '<0252> <0052>',
        '<0264> <0045>',
        '<02D3> <004C>',
        '<0002> <0020>',
        'endbfchar',
        'endcmap',
    ]);
    $cmapStream = gzcompress($cmap);

    // Mix <hex> and 2-byte binary literal strings just like Canva/Skia/Chrome PDFs.
    $pageContent = gzcompress("BT /F8 14 Tf 1 0 0 -1 0 15 Tm <01A5> Tj 10 0 Td <01F8> Tj 10 0 Td (\x02R) Tj 10 0 Td (\x02R) Tj 10 0 Td (\x02d) Tj 10 0 Td <02D3> Tj ET");

    $pdf = "%PDF-1.4\n"
        ."1 0 obj << /Type /Page /Resources << /Font << /F8 2 0 R >> >> /Contents 4 0 R >> endobj\n"
        ."2 0 obj << /Type /Font /Subtype /Type0 /Encoding /Identity-H /ToUnicode 3 0 R >> endobj\n"
        .'3 0 obj << /Filter /FlateDecode /Length '.strlen($cmapStream)." >> stream\n{$cmapStream}\nendstream endobj\n"
        .'4 0 obj << /Filter /FlateDecode /Length '.strlen($pageContent)." >> stream\n{$pageContent}\nendstream endobj\n"
        .'%%EOF';

    $text = app(DocumentTextExtractor::class)->extractFromPdfBytes($pdf);

    expect($text)->toBe('FARREL');
});

test('HR can define weighted screening criteria per job in Filament and view normalized weights', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    Livewire::actingAs($admin)->test(CreateJob::class)
        ->fillForm([
            'title' => 'Senior Laravel Engineer',
            'department' => 'Engineering',
            'location' => 'Surabaya',
            'status' => 'open',
            'description' => 'Bangun sistem rekrutmen AI.',
            'required_skills' => ['PHP', 'Laravel', 'PostgreSQL'],
            'criteria' => [
                [
                    'name' => 'Keahlian Laravel & Arsitektur',
                    'weight' => 60,
                    'description' => 'Penguasaan Laravel, Eloquent, dan pengujian otomatis.',
                ],
                [
                    'name' => 'Pengalaman Produksi',
                    'weight' => 20,
                    'description' => 'Pengalaman mengelola aplikasi produksi minimal 3 tahun.',
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $job = Job::query()->with('criteria')->sole();
    expect($job->criteria)->toHaveCount(2);

    $effective = $job->effectiveCriteria();
    expect($effective[0]['name'])->toBe('Keahlian Laravel & Arsitektur');
    expect($effective[0]['normalized_weight'])->toBe(75.0);
    expect($effective[1]['name'])->toBe('Pengalaman Produksi');
    expect($effective[1]['normalized_weight'])->toBe(25.0);

    Livewire::actingAs($admin)->test(ViewJob::class, ['record' => $job->getRouteKey()])
        ->assertSee('Keahlian Laravel & Arsitektur')
        ->assertSee('75%')
        ->assertSee('Pengalaman Produksi')
        ->assertSee('25%');
});

test('AI screening extracts CV experience, skills, and education and computes exact weighted score server-side', function () {
    Storage::fake('r2');

    $job = Job::factory()->create([
        'title' => 'Backend Engineer',
        'required_skills' => ['PHP', 'Laravel', 'PostgreSQL'],
        'min_experience_years' => 3,
    ]);
    $critSkills = JobCriterion::factory()->create([
        'job_id' => $job->id, 'name' => 'Keahlian Teknis', 'weight' => 60, 'sort_order' => 1,
    ]);
    $critExp = JobCriterion::factory()->create([
        'job_id' => $job->id, 'name' => 'Pengalaman Relevan', 'weight' => 40, 'sort_order' => 2,
    ]);

    $application = Application::factory()->create([
        'company_id' => $job->company_id,
        'job_id' => $job->id,
        'status' => 'received',
    ]);

    $pdfPath = "applications/{$application->company_id}/{$application->id}/resume.pdf";
    Storage::disk('r2')->put($pdfPath, buildSamplePdfBytes('Pengalaman 4 tahun PHP Laravel PostgreSQL di PT Karya Digital. S1 Informatika ITS.'));
    $application->documents()->create([
        'type' => 'resume',
        'file_name' => 'resume.pdf',
        'file_path' => $pdfPath,
        'mime_type' => 'application/pdf',
        'size_bytes' => 1024,
        'parsing_status' => 'pending',
    ]);

    $capturedMessages = null;
    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->once()->andReturnUsing(function (array $messages) use (&$capturedMessages, $critSkills, $critExp): array {
        $capturedMessages = $messages;

        $json = json_encode([
            'extracted' => [
                'skills' => ['PHP', 'Laravel', 'PostgreSQL', 'Docker'],
                'experience_years' => 4,
                'education_level' => 'S1 Teknik Informatika',
                'experiences' => [
                    [
                        'role' => 'Backend Engineer',
                        'company' => 'PT Karya Digital',
                        'period' => '2022 - 2026',
                        'highlights' => 'Membangun API Laravel dan optimasi PostgreSQL.',
                    ],
                ],
                'educations' => [
                    [
                        'institution' => 'Institut Teknologi Sepuluh Nopember',
                        'degree' => 'S1 Teknik Informatika',
                        'year' => '2022',
                    ],
                ],
            ],
            'evaluation' => [
                'matched_skills' => ['PHP', 'Laravel', 'PostgreSQL'],
                'missing_skills' => [],
                'criteria_scores' => [
                    ['id' => "criterion_{$critSkills->id}", 'name' => 'Keahlian Teknis', 'score' => 90, 'reasoning' => 'Semua skill wajib terpenuhi.'],
                    ['id' => "criterion_{$critExp->id}", 'name' => 'Pengalaman Relevan', 'score' => 50, 'reasoning' => 'Pengalaman relevan cukup baik namun perlu pendalaman skala sistem.'],
                ],
                'recommendation' => 'shortlist',
                'summary' => 'Kandidat kuat secara teknis Laravel dan PostgreSQL dengan pengalaman 4 tahun.',
                'risk_flags' => ['Verifikasi pengalaman arsitektur high-traffic saat wawancara.'],
            ],
        ], JSON_UNESCAPED_UNICODE);

        return [
            'content' => "<think>Analyzing candidate resume...</think>\n```json\n{$json}\n```",
            'model' => 'qwen3:14b',
            'provider' => 'ollama',
            'prompt_tokens' => 500,
            'completion_tokens' => 250,
            'total_tokens' => 750,
        ];
    });
    app()->instance(LlmClientInterface::class, $mockLlm);

    $screening = app(ApplicationScreeningService::class)->analyze($application);

    // Weighted math verified server-side: (90 * 60 + 50 * 40) / 100 = 74
    expect($screening->status)->toBe('success');
    expect($screening->match_score)->toBe(74);
    expect($screening->recommendation)->toBe('shortlist');
    expect($screening->experience_years)->toBe(4);
    expect($screening->education_level)->toBe('S1 Teknik Informatika');
    expect($screening->candidate_skills)->toBe(['PHP', 'Laravel', 'PostgreSQL', 'Docker']);
    expect($screening->matched_skills)->toBe(['PHP', 'Laravel', 'PostgreSQL']);
    expect($screening->parsed_response['extracted']['experiences'][0]['company'])->toBe('PT Karya Digital');
    expect($screening->parsed_response['extracted']['educations'][0]['institution'])->toBe('Institut Teknologi Sepuluh Nopember');
    expect($screening->parsed_response['criteria_scores'][0]['weight'])->toEqual(60);
    expect($screening->parsed_response['criteria_scores'][0]['score'])->toBe(90);

    // Prompt safety: candidate text is fenced inside <candidate_submission>
    expect($capturedMessages[1]['content'])->toContain('<candidate_submission>');
    expect($capturedMessages[1]['content'])->toContain('PT Karya Digital');

    $application->refresh();
    expect($application->latest_match_score)->toBe(74);
    expect($application->latest_ai_status)->toBe('success');
    expect($application->status)->toBe('scored');
});

test('re-analyzing a human-reviewed application preserves human decision status and handles LLM failures gracefully', function () {
    $job = Job::factory()->create();
    $application = Application::factory()->create([
        'company_id' => $job->company_id,
        'job_id' => $job->id,
        'status' => 'shortlisted',
    ]);

    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->once()->andThrow(new LlmException('Ollama unreachable', 503));
    app()->instance(LlmClientInterface::class, $mockLlm);

    $screening = app(ApplicationScreeningService::class)->analyze($application);

    expect($screening->status)->toBe('failed');
    expect($screening->error_message)->toContain('Ollama unreachable');
    expect($application->fresh()->status)->toBe('shortlisted');
    expect($application->fresh()->latest_ai_status)->toBe('failed');
});

test('HR can run AI analysis from ViewApplication and batch-compare applicants from ViewJob', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $viewer = User::factory()->create(['company_id' => $admin->company_id, 'role' => 'viewer']);

    $job = Job::factory()->create(['company_id' => $admin->company_id, 'status' => 'open']);
    $criterion = JobCriterion::factory()->create([
        'job_id' => $job->id, 'name' => 'Kesesuaian Peran', 'weight' => 100,
    ]);

    $firstApp = Application::factory()->create(['company_id' => $admin->company_id, 'job_id' => $job->id, 'status' => 'received']);
    $secondApp = Application::factory()->create(['company_id' => $admin->company_id, 'job_id' => $job->id, 'status' => 'received']);

    $callCount = 0;
    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->times(2)->andReturnUsing(function () use (&$callCount, $criterion): array {
        $callCount++;
        $score = $callCount === 1 ? 88 : 62;
        $rec = $callCount === 1 ? 'strong_match' : 'review';

        return [
            'content' => json_encode([
                'extracted' => [
                    'skills' => ['Laravel', 'SQL'],
                    'experience_years' => $callCount === 1 ? 5 : 1,
                    'education_level' => 'S1 Informatika',
                    'experiences' => [['role' => 'Engineer', 'company' => 'Acme', 'period' => '2021-2026', 'highlights' => 'Backend']],
                    'educations' => [['institution' => 'ITS', 'degree' => 'S1 Informatika', 'year' => '2021']],
                ],
                'evaluation' => [
                    'matched_skills' => ['Laravel'],
                    'missing_skills' => [],
                    'criteria_scores' => [
                        ['id' => "criterion_{$criterion->id}", 'name' => 'Kesesuaian Peran', 'score' => $score, 'reasoning' => 'Evaluasi konsisten sesuai bobot.'],
                    ],
                    'recommendation' => $rec,
                    'summary' => "Ringkasan kandidat #{$callCount}.",
                    'risk_flags' => [],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'model' => 'qwen3:14b',
            'provider' => 'ollama',
            'prompt_tokens' => 100,
            'completion_tokens' => 100,
            'total_tokens' => 200,
        ];
    });
    app()->instance(LlmClientInterface::class, $mockLlm);

    // Viewer cannot trigger AI analysis.
    Livewire::actingAs($viewer)->test(ViewApplication::class, ['record' => $firstApp->getRouteKey()])
        ->assertActionHidden('analyzeAi');

    // Admin batch-analyzes all applicants for the job using the same criteria & weights.
    Livewire::actingAs($admin)->test(ViewJob::class, ['record' => $job->getRouteKey()])
        ->assertActionVisible('analyzeApplications')
        ->callAction('analyzeApplications', ['reanalyze_scored' => false])
        ->assertHasNoActionErrors();

    expect($firstApp->fresh()->latest_match_score)->toBe(88);
    expect($secondApp->fresh()->latest_match_score)->toBe(62);
    expect(AiScreening::query()->count())->toBe(2);

    // ViewApplication displays extracted CV sections and weighted criteria breakdown.
    Livewire::actingAs($admin)->test(ViewApplication::class, ['record' => $firstApp->getRouteKey()])
        ->assertSee('Hasil Ekstraksi CV (AI)')
        ->assertSee('Analisis & Penilaian Kriteria (AI)')
        ->assertSee('88 / 100')
        ->assertSee('Sangat Cocok')
        ->assertSee('Kesesuaian Peran')
        ->assertSee('Evaluasi konsisten sesuai bobot.')
        ->assertSee('S1 Informatika');

    // ApplicationsRelationManager displays both candidates' scores & recommendations for comparison.
    Livewire::actingAs($admin)->test(ApplicationsRelationManager::class, [
        'ownerRecord' => $job,
        'pageClass' => ViewJob::class,
    ])
        ->assertSee('88%')
        ->assertSee('Sangat Cocok')
        ->assertSee('62%')
        ->assertSee('Perlu Ditinjau');
});

test('non-CV files like study material PDFs are strictly rejected with capped score and cleared hallucinated skills', function () {
    Storage::fake('r2');

    $admin = User::factory()->create(['role' => 'admin']);
    $job = Job::factory()->create([
        'company_id' => $admin->company_id,
        'required_skills' => ['PHP', 'Laravel'],
    ]);
    $criterion = JobCriterion::factory()->create([
        'job_id' => $job->id, 'name' => 'Keahlian Teknis', 'weight' => 100,
    ]);
    $application = Application::factory()->create([
        'company_id' => $admin->company_id,
        'job_id' => $job->id,
        'status' => 'received',
    ]);

    $pdfPath = "applications/{$application->company_id}/{$application->id}/modul-kuliah.pdf";
    Storage::disk('r2')->put($pdfPath, buildSamplePdfBytes('Bab 3 Pengantar Basis Data Relasional dan Normalisasi SQL'));
    $application->documents()->create([
        'type' => 'resume',
        'file_name' => 'modul-kuliah.pdf',
        'file_path' => $pdfPath,
        'mime_type' => 'application/pdf',
        'size_bytes' => 1024,
        'parsing_status' => 'pending',
    ]);

    // Even if an LLM mistakenly returns high scores or extracted skills, server-side guardrails enforce strict rejection.
    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->once()->andReturn([
        'content' => json_encode([
            'document_audit' => [
                'resume_is_valid_cv' => false,
                'resume_detected_type' => 'Materi Pembelajaran / Slide Kuliah',
                'resume_validation_reason' => 'Isi berkas adalah modul kuliah basis data, bukan CV/Resume pelamar.',
                'supporting_documents_valid' => true,
                'form_answers_quality' => 'valid',
                'form_answers_notes' => 'Jawaban formulir cukup jelas.',
            ],
            'extracted' => [
                'skills' => ['SQL'],
                'experience_years' => 2,
                'education_level' => 'S1',
                'experiences' => [['role' => 'Dummy', 'company' => 'Dummy', 'period' => '2024', 'highlights' => 'Hallucinated']],
                'educations' => [],
            ],
            'evaluation' => [
                'matched_skills' => ['SQL'],
                'missing_skills' => [],
                'criteria_scores' => [
                    ['id' => "criterion_{$criterion->id}", 'name' => 'Keahlian Teknis', 'score' => 80, 'reasoning' => 'Ada kata SQL di PDF.'],
                ],
                'recommendation' => 'shortlist',
                'summary' => 'Pelamar mengunggah materi kuliah.',
                'risk_flags' => [],
            ],
        ], JSON_UNESCAPED_UNICODE),
        'model' => 'qwen3:14b',
        'provider' => 'senopati',
        'prompt_tokens' => 200,
        'completion_tokens' => 150,
        'total_tokens' => 350,
    ]);
    app()->instance(LlmClientInterface::class, $mockLlm);

    $screening = app(ApplicationScreeningService::class)->analyze($application);

    expect($screening->status)->toBe('success');
    expect($screening->match_score)->toBeLessThanOrEqual(25);
    expect($screening->recommendation)->toBe('reject');
    expect($screening->candidate_skills)->toBe([]);
    expect($screening->matched_skills)->toBe([]);
    expect($screening->missing_skills)->toBe(['PHP', 'Laravel']);
    expect($screening->experience_years)->toBe(0);
    expect($screening->education_level)->toBeNull();
    expect($screening->risk_flags[0])->toContain('Berkas CV tidak valid');
    expect($screening->parsed_response['document_audit']['resume_is_valid_cv'])->toBeFalse();

    Livewire::actingAs($admin)->test(ViewApplication::class, ['record' => $application->getRouteKey()])
        ->assertSee('Tidak Valid (Materi Pembelajaran / Slide Kuliah)')
        ->assertSee('Kurang Cocok')
        ->assertSee('Berkas CV tidak valid');
});

test('low-effort or irrelevant form answers downgrade recommendation and flag risk', function () {
    $job = Job::factory()->create();
    $criterion = JobCriterion::factory()->create(['job_id' => $job->id, 'name' => 'Kesesuaian', 'weight' => 100]);
    $application = Application::factory()->create(['company_id' => $job->company_id, 'job_id' => $job->id]);

    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->once()->andReturn([
        'content' => json_encode([
            'document_audit' => [
                'resume_is_valid_cv' => true,
                'resume_detected_type' => 'CV/Resume',
                'resume_validation_reason' => 'CV valid.',
                'supporting_documents_valid' => true,
                'form_answers_quality' => 'low_effort',
                'form_answers_notes' => 'Jawaban formulir hanya diisi "-" dan "test".',
            ],
            'extracted' => [
                'skills' => ['Laravel'],
                'experience_years' => 3,
                'education_level' => 'S1',
                'experiences' => [],
                'educations' => [],
            ],
            'evaluation' => [
                'matched_skills' => ['Laravel'],
                'missing_skills' => [],
                'criteria_scores' => [
                    ['id' => "criterion_{$criterion->id}", 'name' => 'Kesesuaian', 'score' => 86, 'reasoning' => 'CV cocok.'],
                ],
                'recommendation' => 'strong_match',
                'summary' => 'CV bagus namun jawaban formulir asal isi.',
                'risk_flags' => [],
            ],
        ], JSON_UNESCAPED_UNICODE),
        'model' => 'qwen3:14b',
        'provider' => 'senopati',
        'prompt_tokens' => 120,
        'completion_tokens' => 100,
        'total_tokens' => 220,
    ]);
    app()->instance(LlmClientInterface::class, $mockLlm);

    $screening = app(ApplicationScreeningService::class)->analyze($application);

    expect($screening->recommendation)->toBe('review');
    expect($screening->risk_flags[0])->toContain('Kualitas jawaban formulir bermasalah');
});
