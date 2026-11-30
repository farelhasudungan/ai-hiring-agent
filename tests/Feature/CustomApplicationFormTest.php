<?php

use App\Filament\Resources\Applications\Pages\ViewApplication;
use App\Filament\Resources\Jobs\Pages\CreateJob;
use App\Filament\Resources\Jobs\Pages\EditJob;
use App\Filament\Resources\Jobs\Pages\ViewJob;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\Job;
use App\Models\JobQuestion;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.env' => 'local']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function fakePdf(string $name = 'resume.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
}

test('admins can build custom application questions per job in Filament', function () {
    $user = User::factory()->create(['role' => 'admin']);

    Livewire::actingAs($user)->test(CreateJob::class)
        ->fillForm([
            'title' => 'AI Platform Engineer',
            'department' => 'Engineering',
            'location' => 'Remote',
            'status' => 'open',
            'description' => 'Build our hiring agents.',
            'required_skills' => ['PHP', 'Laravel'],
            'questions' => [
                [
                    'label' => 'Ekspektasi gaji bulanan (IDR)',
                    'type' => 'number',
                    'is_required' => true,
                    'placeholder' => '15000000',
                    'help_text' => 'Masukkan angka dalam rupiah.',
                ],
                [
                    'label' => 'Bahasa pemrograman utama',
                    'type' => 'select',
                    'is_required' => true,
                    'options' => ['PHP', 'Python', 'Go'],
                ],
                [
                    'label' => 'Bersedia bekerja hybrid?',
                    'type' => 'yes_no',
                    'is_required' => false,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $job = Job::query()->with('questions')->sole();
    expect($job->questions)->toHaveCount(3);
    expect($job->questions[0]->label)->toBe('Ekspektasi gaji bulanan (IDR)');
    expect($job->questions[0]->type)->toBe('number');
    expect($job->questions[0]->is_required)->toBeTrue();
    expect($job->questions[0]->key)->not->toBeEmpty();
    expect($job->questions[1]->options)->toBe(['PHP', 'Python', 'Go']);
    expect($job->questions[2]->type)->toBe('yes_no');

    Livewire::actingAs($user)->test(ViewJob::class, ['record' => $job->getRouteKey()])
        ->assertSee('Ekspektasi gaji bulanan (IDR)')
        ->assertSee('Bahasa pemrograman utama')
        ->assertSee($job->portalUrl(), false);
});

test('choice question types require at least two options in Filament job editor', function () {
    $user = User::factory()->create(['role' => 'admin']);
    $job = Job::factory()->create(['company_id' => $user->company_id]);

    Livewire::actingAs($user)->test(EditJob::class, ['record' => $job->getRouteKey()])
        ->fillForm([
            'questions' => [
                [
                    'label' => 'Lokasi preferensi',
                    'type' => 'radio',
                    'is_required' => true,
                    'options' => ['Hanya satu'],
                ],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['questions.0.options']);

    $this->assertDatabaseCount('job_questions', 0);
});

test('multi-step application form adapts step count based on custom job questions', function () {
    $jobWithoutQuestions = Job::factory()->create(['status' => 'open']);
    $jobWithQuestions = Job::factory()->create(['status' => 'open']);
    JobQuestion::factory()->create([
        'job_id' => $jobWithQuestions->id,
        'label' => 'Kapan Anda bisa mulai bekerja?',
        'type' => 'date',
        'is_required' => true,
    ]);

    $this->get(route('jobs.apply', $jobWithoutQuestions))
        ->assertOk()
        ->assertSee('data-total-steps="3"', false)
        ->assertSee('Informasi Pribadi')
        ->assertSee('Pengalaman & CV')
        ->assertSee('Tinjau & Kirim')
        ->assertDontSee('Pertanyaan Lamaran');

    $this->get(route('jobs.apply', $jobWithQuestions))
        ->assertOk()
        ->assertSee('data-total-steps="4"', false)
        ->assertSee('Pertanyaan Lamaran')
        ->assertSee('Kapan Anda bisa mulai bekerja?');
});

test('candidates can submit Workday-style experience, education, and all custom question types', function () {
    Storage::fake('r2');

    $job = Job::factory()->create(['status' => 'open']);
    $qSalary = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Ekspektasi gaji', 'type' => 'number', 'is_required' => true, 'sort_order' => 1,
    ]);
    $qRole = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Track pilihan', 'type' => 'select', 'options' => ['Backend', 'ML'], 'is_required' => true, 'sort_order' => 2,
    ]);
    $qSkills = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Stack dikuasai', 'type' => 'checkbox', 'options' => ['Laravel', 'PostgreSQL', 'Docker'], 'is_required' => true, 'sort_order' => 3,
    ]);
    $qRelocate = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Bersedia relokasi?', 'type' => 'yes_no', 'is_required' => true, 'sort_order' => 4,
    ]);
    $qStartDate = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Tanggal mulai', 'type' => 'date', 'is_required' => true, 'sort_order' => 5,
    ]);
    $qGithub = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Profil GitHub', 'type' => 'url', 'is_required' => false, 'sort_order' => 6,
    ]);
    $qCert = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Sertifikat pendukung', 'type' => 'file', 'is_required' => true, 'sort_order' => 7,
    ]);

    $this->post(route('jobs.applications.store', $job), [
        'full_name' => 'Raka Mahendra',
        'email' => 'raka@example.com',
        'phone' => '+628111222333',
        'current_location' => 'Surabaya, Indonesia',
        'headline' => 'Fullstack Laravel & AI Engineer',
        'work_experiences' => [
            [
                'title' => 'Backend Engineer',
                'company' => 'Nusantara Labs',
                'period' => '2024 – Sekarang',
                'description' => 'Membangun layanan rekrutmen otomatis.',
            ],
            // Blank row should be filtered out cleanly
            ['title' => '', 'company' => '', 'period' => '', 'description' => ''],
        ],
        'educations' => [
            [
                'institution' => 'Institut Teknologi Sepuluh Nopember',
                'degree' => 'S1 Teknik Informatika',
                'graduation_year' => '2026',
            ],
        ],
        'resume' => fakePdf('cv-raka.pdf'),
        'answers' => [
            $qSalary->id => '18000000',
            $qRole->id => 'Backend',
            $qSkills->id => ['Laravel', 'Docker'],
            $qRelocate->id => 'yes',
            $qStartDate->id => '2026-12-15',
            $qGithub->id => 'https://github.com/raka',
            $qCert->id => fakePdf('certificate.pdf'),
        ],
        'consent' => '1',
    ])->assertRedirect(route('jobs.apply', $job))->assertSessionHas('application_submitted', true)->assertSessionHasNoErrors();

    $application = Application::query()->with(['answers.document', 'documents'])->sole();
    expect($application->candidate_profile)->toBe([
        'current_location' => 'Surabaya, Indonesia',
        'headline' => 'Fullstack Laravel & AI Engineer',
        'work_experiences' => [
            [
                'title' => 'Backend Engineer',
                'company' => 'Nusantara Labs',
                'period' => '2024 – Sekarang',
                'description' => 'Membangun layanan rekrutmen otomatis.',
            ],
        ],
        'educations' => [
            [
                'institution' => 'Institut Teknologi Sepuluh Nopember',
                'degree' => 'S1 Teknik Informatika',
                'graduation_year' => '2026',
            ],
        ],
    ]);

    expect($application->answers)->toHaveCount(7);
    expect($application->documents)->toHaveCount(2);

    $answersByQuestion = $application->answers->keyBy('job_question_id');
    expect($answersByQuestion[$qSalary->id]->answer_text)->toBe('18000000');
    expect($answersByQuestion[$qRole->id]->answer_text)->toBe('Backend');
    expect($answersByQuestion[$qSkills->id]->answer_json)->toBe(['Laravel', 'Docker']);
    expect($answersByQuestion[$qRelocate->id]->displayValue())->toBe('Ya');
    expect($answersByQuestion[$qStartDate->id]->answer_text)->toBe('2026-12-15');
    expect($answersByQuestion[$qGithub->id]->answer_text)->toBe('https://github.com/raka');
    expect($answersByQuestion[$qCert->id]->document)->not->toBeNull();
    Storage::disk('r2')->assertExists($answersByQuestion[$qCert->id]->document->file_path);

    // Company admin sees both experience profile and custom question answers in Filament ViewApplication.
    $admin = User::factory()->create(['company_id' => $job->company_id, 'role' => 'admin']);
    Livewire::actingAs($admin)->test(ViewApplication::class, ['record' => $application->getRouteKey()])
        ->assertSee('Surabaya, Indonesia')
        ->assertSee('Nusantara Labs')
        ->assertSee('Institut Teknologi Sepuluh Nopember')
        ->assertSee('Ekspektasi gaji')
        ->assertSee('18000000')
        ->assertSee('Laravel, Docker')
        ->assertSee('certificate.pdf');
});

test('custom question validation rejects missing required answers and invalid option values', function () {
    Storage::fake('r2');

    $job = Job::factory()->create(['status' => 'open']);
    $qRequired = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Alasan bergabung', 'type' => 'textarea', 'is_required' => true,
    ]);
    $qSelect = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Level senioritas', 'type' => 'select', 'options' => ['Junior', 'Mid', 'Senior'], 'is_required' => true,
    ]);
    $qYesNo = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Punya izin kerja?', 'type' => 'yes_no', 'is_required' => true,
    ]);
    $qUrl = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Demo URL', 'type' => 'url', 'is_required' => false,
    ]);

    $this->post(route('jobs.applications.store', $job), [
        'full_name' => 'Raka Mahendra',
        'email' => 'raka@example.com',
        'phone' => '+628111222333',
        'resume' => fakePdf(),
        'answers' => [
            $qRequired->id => '',
            $qSelect->id => 'Principal',
            $qYesNo->id => 'maybe',
            $qUrl->id => 'javascript:alert(1)',
        ],
        'consent' => '1',
    ])->assertSessionHasErrors([
        "answers.{$qRequired->id}",
        "answers.{$qSelect->id}",
        "answers.{$qYesNo->id}",
        "answers.{$qUrl->id}",
    ]);

    $this->assertDatabaseCount('applications', 0);
    $this->assertDatabaseCount('application_answers', 0);
    expect(Storage::disk('r2')->allFiles())->toBe([]);
});

test('failed application rolls back custom question answers and cleans up custom uploaded files', function () {
    Storage::fake('r2');
    Exceptions::fake();

    $job = Job::factory()->create(['status' => 'open']);
    $qFile = JobQuestion::factory()->create([
        'job_id' => $job->id, 'label' => 'Portofolio PDF', 'type' => 'file', 'is_required' => true,
    ]);

    ActivityLog::creating(function (): never {
        throw new RuntimeException('Audit write failed.');
    });

    $this->post(route('jobs.applications.store', $job), [
        'full_name' => 'Raka Mahendra',
        'email' => 'raka@example.com',
        'phone' => '+628111222333',
        'resume' => fakePdf(),
        'answers' => [
            $qFile->id => fakePdf('portfolio.pdf'),
        ],
        'consent' => '1',
    ])->assertInternalServerError();

    $this->assertDatabaseCount('applications', 0);
    $this->assertDatabaseCount('application_answers', 0);
    $this->assertDatabaseCount('application_documents', 0);
    expect(Storage::disk('r2')->allFiles())->toBe([]);
});

test('candidates can attach supporting documents such as transcript and diploma alongside their CV', function () {
    Storage::fake('r2');

    $job = Job::factory()->create(['status' => 'open']);

    $this->post(route('jobs.applications.store', $job), [
        'full_name' => 'Alya Kusuma',
        'email' => 'alya@example.com',
        'phone' => '+628123400999',
        'resume' => fakePdf('cv-alya.pdf'),
        'additional_documents' => [
            [
                'type' => 'transcript',
                'label' => 'Transkrip Nilai S1',
                'file' => fakePdf('transkrip.pdf'),
            ],
            [
                'type' => 'diploma',
                'label' => '',
                'file' => fakePdf('ijazah-its.pdf'),
            ],
        ],
        'consent' => '1',
    ])->assertRedirect(route('jobs.apply', $job))->assertSessionHas('application_submitted', true)->assertSessionHasNoErrors();

    $application = Application::query()->with('documents')->sole();
    expect($application->documents)->toHaveCount(3);

    $transcript = $application->documents->firstWhere('type', 'transcript');
    $diploma = $application->documents->firstWhere('type', 'diploma');

    expect($transcript)->not->toBeNull();
    expect($transcript->file_name)->toBe('Transkrip Nilai S1.pdf');
    expect($diploma)->not->toBeNull();
    expect($diploma->file_name)->toBe('ijazah-its.pdf');
    Storage::disk('r2')->assertExists([$transcript->file_path, $diploma->file_path]);

    $admin = User::factory()->create(['company_id' => $job->company_id, 'role' => 'admin']);
    Livewire::actingAs($admin)->test(ViewApplication::class, ['record' => $application->getRouteKey()])
        ->assertSee('Transkrip Nilai')
        ->assertSee('Transkrip Nilai S1.pdf')
        ->assertSee('Ijazah')
        ->assertSee('ijazah-its.pdf');
});

test('supporting documents reject invalid types and disallowed files', function () {
    Storage::fake('r2');
    $job = Job::factory()->create(['status' => 'open']);

    $this->post(route('jobs.applications.store', $job), [
        'full_name' => 'Alya Kusuma',
        'email' => 'alya@example.com',
        'phone' => '+628123400999',
        'resume' => fakePdf(),
        'additional_documents' => [
            [
                'type' => 'invalid_type',
                'label' => 'Dokumen aneh',
                'file' => UploadedFile::fake()->create('script.txt', 1, 'text/plain'),
            ],
        ],
        'consent' => '1',
    ])->assertSessionHasErrors([
        'additional_documents.0.type',
        'additional_documents.0.file',
    ]);

    $this->assertDatabaseCount('applications', 0);
    expect(Storage::disk('r2')->allFiles())->toBe([]);
});

test('admins can upload additional supporting documents to an application while viewers cannot', function () {
    Storage::fake('r2');

    $admin = User::factory()->create(['role' => 'admin']);
    $viewer = User::factory()->create(['company_id' => $admin->company_id, 'role' => 'viewer']);
    $application = Application::factory()->create(['company_id' => $admin->company_id]);

    Livewire::actingAs($viewer)->test(ViewApplication::class, ['record' => $application->getRouteKey()])
        ->assertActionHidden('uploadDocument');

    Livewire::actingAs($admin)->test(ViewApplication::class, ['record' => $application->getRouteKey()])
        ->assertActionVisible('uploadDocument')
        ->callAction('uploadDocument', [
            'type' => 'transcript',
            'label' => 'Transkrip Nilai Resmi',
            'file' => fakePdf('official-transcript.pdf'),
        ])
        ->assertHasNoActionErrors();

    $document = $application->documents()->sole();
    expect($document->type)->toBe('transcript');
    expect($document->file_name)->toBe('Transkrip Nilai Resmi.pdf');
    expect($document->file_path)->toStartWith("applications/{$admin->company_id}/{$application->id}/");
    Storage::disk('r2')->assertExists($document->file_path);
    expect(ActivityLog::query()->where('application_id', $application->id)->exists())->toBeTrue();
});
