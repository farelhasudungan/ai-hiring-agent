<?php

use App\Filament\Pages\CompanyAiAssistant;
use App\Models\AiScreening;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\ChatLog;
use App\Models\ChatSession;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\Hiring\CompanyHiringContextService;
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

function sampleCvPdf(string $text): string
{
    $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    $stream = gzcompress("BT /F1 12 Tf 72 720 Td ({$escaped}) Tj ET");

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n{$stream}\nendstream\nendobj\n%%EOF";
}

test('guests cannot access the admin company AI assistant page', function () {
    $this->get(CompanyAiAssistant::getUrl())->assertRedirectToRoute('filament.admin.auth.login');
    Livewire::test(CompanyAiAssistant::class)->assertForbidden();
});

test('company hiring context snapshot is strictly isolated to the signed in company and extracts unparsed CVs', function () {
    Storage::fake('r2');

    $mercor = Company::factory()->create(['name' => 'Mercor', 'slug' => 'mercor']);
    $otherCompany = Company::factory()->create(['name' => 'SecretCompetitor', 'slug' => 'secret-comp']);

    $admin = User::factory()->create(['company_id' => $mercor->id, 'role' => 'admin']);

    $mercorJob = Job::factory()->create([
        'company_id' => $mercor->id,
        'title' => 'AI Engineer',
        'status' => 'open',
    ]);
    $otherJob = Job::factory()->create([
        'company_id' => $otherCompany->id,
        'title' => 'Competitor Secret Role',
        'status' => 'open',
    ]);

    $nadia = Candidate::factory()->create([
        'company_id' => $mercor->id,
        'full_name' => 'Nadia Kusuma',
        'email' => 'nadia@example.com',
    ]);
    $mercorApp1 = Application::factory()->create([
        'company_id' => $mercor->id,
        'job_id' => $mercorJob->id,
        'candidate_id' => $nadia->id,
        'status' => 'shortlisted',
        'latest_match_score' => 91,
    ]);
    $mercorApp2 = Application::factory()->create([
        'company_id' => $mercor->id,
        'job_id' => $mercorJob->id,
        'status' => 'received',
    ]);

    $cvPath = "applications/{$mercor->id}/{$mercorApp1->id}/cv-nadia.pdf";
    Storage::disk('r2')->put($cvPath, sampleCvPdf('Nadia Kusuma - 5 tahun Python PyTorch dan LLM Agents'));
    $mercorApp1->documents()->create([
        'type' => 'resume',
        'file_name' => 'cv-nadia.pdf',
        'file_path' => $cvPath,
        'mime_type' => 'application/pdf',
        'size_bytes' => 1024,
        'parsing_status' => 'pending',
    ]);

    $otherCandidate = Candidate::factory()->create([
        'company_id' => $otherCompany->id,
        'full_name' => 'Confidential Rival Candidate',
    ]);
    Application::factory()->create([
        'company_id' => $otherCompany->id,
        'job_id' => $otherJob->id,
        'candidate_id' => $otherCandidate->id,
    ]);

    $snapshot = app(CompanyHiringContextService::class)->buildSnapshot($admin, 'Bagaimana isi CV Nadia dan berapa lamaran masuk?');
    $serialized = json_encode($snapshot, JSON_UNESCAPED_UNICODE);

    expect($snapshot['perusahaan']['nama'])->toBe('Mercor');
    expect($snapshot['ringkasan_statistik']['total_lamaran'])->toBe(2);
    expect($snapshot['ringkasan_statistik']['total_lowongan'])->toBe(1);
    expect($serialized)->toContain('Nadia Kusuma');
    expect($serialized)->toContain('5 tahun Python PyTorch dan LLM Agents');
    expect($serialized)->not->toContain('SecretCompetitor');
    expect($serialized)->not->toContain('Competitor Secret Role');
    expect($serialized)->not->toContain('Confidential Rival Candidate');
});

test('admin can ask the AI assistant about company applications and CV details in Filament', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $job = Job::factory()->create(['company_id' => $admin->company_id, 'title' => 'Backend Laravel', 'status' => 'open']);
    $candidate = Candidate::factory()->create(['company_id' => $admin->company_id, 'full_name' => 'Budi Santoso']);
    $application = Application::factory()->create([
        'company_id' => $admin->company_id,
        'job_id' => $job->id,
        'candidate_id' => $candidate->id,
        'status' => 'scored',
        'latest_match_score' => 86,
    ]);
    AiScreening::factory()->create([
        'application_id' => $application->id,
        'job_id' => $job->id,
        'status' => 'success',
        'match_score' => 86,
        'recommendation' => 'strong_match',
        'summary' => 'Budi berpengalaman 4 tahun di Laravel dan PostgreSQL.',
    ]);

    $capturedMessages = null;
    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->once()->andReturnUsing(function (array $messages) use (&$capturedMessages): array {
        $capturedMessages = $messages;

        return [
            'content' => "<think>Checking database counts...</think>\nSaat ini terdapat **1 lamaran masuk** untuk posisi **Backend Laravel**.\n\n- **Budi Santoso** (Skor AI: **86/100**, Sangat Cocok).",
            'model' => 'qwen3:14b',
            'provider' => 'senopati',
            'prompt_tokens' => 240,
            'completion_tokens' => 60,
            'total_tokens' => 300,
        ];
    });
    app()->instance(LlmClientInterface::class, $mockLlm);

    $this->actingAs($admin)->get(CompanyAiAssistant::getUrl())
        ->assertOk()
        ->assertSee('Asisten AI Rekrutmen')
        ->assertSee('1 lamaran masuk');

    Livewire::actingAs($admin)->test(CompanyAiAssistant::class)
        ->set('prompt', 'Berapa lamaran yang masuk dan siapa kandidat terbaik?')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('prompt', '')
        ->assertSee('1 lamaran masuk')
        ->assertSee('Budi Santoso')
        ->assertDontSee('<think>');

    expect($capturedMessages[0]['content'])->toContain('<company_database_snapshot>');
    expect($capturedMessages[0]['content'])->toContain('Budi Santoso');
    expect($capturedMessages[0]['content'])->toContain('Backend Laravel');

    expect(ChatSession::query()->whereBelongsTo($admin)->count())->toBe(1);
    expect(ChatLog::query()->where('user_id', $admin->id)->count())->toBe(1);
});

test('admin cannot scope AI assistant filter to another company job or view another user session', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $otherJob = Job::factory()->create();
    $otherUser = User::factory()->create(['company_id' => $admin->company_id]);
    $otherSession = ChatSession::factory()->create(['user_id' => $otherUser->id]);

    Livewire::actingAs($admin)->test(CompanyAiAssistant::class)
        ->set('selectedJobId', $otherJob->id)
        ->set('prompt', 'Berapa lamaran masuk?')
        ->call('sendMessage')
        ->assertHasErrors('selectedJobId');

    Livewire::actingAs($admin)->test(CompanyAiAssistant::class)
        ->call('selectSession', $otherSession->id)
        ->assertNotFound();
});

test('LLM outage displays a friendly error message in the AI assistant without crashing', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $mockLlm = Mockery::mock(LlmClientInterface::class);
    $mockLlm->shouldReceive('chat')->once()->andThrow(new LlmException('Layanan Senopati AI ITS tidak dapat dihubungi.', 503));
    app()->instance(LlmClientInterface::class, $mockLlm);

    Livewire::actingAs($admin)->test(CompanyAiAssistant::class)
        ->set('prompt', 'Berapa total lamaran?')
        ->call('sendMessage')
        ->assertSet('errorMessage', 'Layanan Senopati AI ITS tidak dapat dihubungi.')
        ->assertSee('Layanan Senopati AI ITS tidak dapat dihubungi.');
});
