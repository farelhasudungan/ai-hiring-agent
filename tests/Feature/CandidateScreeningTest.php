<?php

use App\Jobs\ScreenApplication;
use App\Models\AiProviderSetting;
use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\Chat\CandidateRetriever;
use App\Services\Chat\Data\CandidateSearchFilters;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
});

function parsedApplication(array $applicationOverrides = [], bool $withProvider = true): Application
{
    $company = Company::factory()->create();

    if ($withProvider) {
        AiProviderSetting::factory()->for($company)->forProvider('openrouter', 'openai/gpt-4o-mini')->create(['api_key' => 'sk-or-test']);
    }

    $job = JobPosting::factory()->for($company, 'company')->create([
        'title' => 'Backend Engineer',
        'requirements' => 'Five years building Laravel APIs.',
        'required_skills' => ['PHP', 'Laravel'],
    ]);

    $application = Application::factory()->create(array_merge([
        'company_id' => $company->id,
        'job_id' => $job->id,
        'full_name' => null,
        'email' => null,
        'phone' => null,
    ], $applicationOverrides));

    ApplicationDocument::factory()->for($application)->create([
        'parsing_status' => 'success',
        'parsed_text' => 'Jane Doe, jane@example.com, 0812345. Senior PHP developer.',
    ]);

    return $application;
}

function aiReply(string $content): void
{
    Http::fake(['https://openrouter.ai/api/v1/chat/completions' => Http::response([
        'model' => 'openai/gpt-4o-mini',
        'choices' => [['message' => ['content' => $content]]],
        'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
    ])]);
}

function validReply(array $overrides = []): string
{
    return json_encode(array_merge([
        'candidate' => ['full_name' => 'Jane Doe', 'email' => 'jane@example.com', 'phone' => '0812345'],
        'score' => 82,
        'recommendation' => 'shortlist',
        'summary' => 'Strong Laravel background.',
        'strengths' => ['Laravel', 'APIs'],
        'gaps' => ['No Docker'],
        'matched_skills' => ['PHP', 'Laravel'],
        'missing_skills' => [],
        'risk_flags' => [],
    ], $overrides));
}

test('a screening stores the core result and the raw markdown', function () {
    $application = parsedApplication();
    $reply = "Here is the result:\n```json\n".validReply()."\n```";
    aiReply($reply);

    app()->call([new ScreenApplication($application), 'handle']);

    $screening = $application->aiScreenings()->sole();

    expect($screening->status)->toBe('success')
        ->and($screening->match_score)->toBe(82)
        ->and($screening->recommendation)->toBe('shortlist')
        ->and($screening->parsed_response['summary'])->toBe('Strong Laravel background.')
        ->and($screening->parsed_response['strengths'])->toBe(['Laravel', 'APIs'])
        ->and($screening->parsed_response['gaps'])->toBe(['No Docker'])
        ->and($screening->matched_skills)->toBe(['PHP', 'Laravel'])
        ->and($screening->summaryMarkdown())->toBe($reply)
        ->and($application->fresh()->status)->toBe('scored')
        ->and($application->fresh()->latest_match_score)->toBe(82);
});

test('the prompt carries the job requirements, the resume and the candidate details', function () {
    $application = parsedApplication(['full_name' => 'Jane D', 'email' => 'jd@example.com', 'phone' => '0800']);
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    Http::assertSent(function (Request $request) {
        $prompt = collect($request['messages'])->pluck('content')->implode("\n");

        return str_contains($prompt, 'Five years building Laravel APIs.')
            && str_contains($prompt, 'PHP, Laravel')
            && str_contains($prompt, 'Senior PHP developer')
            && str_contains($prompt, 'jd@example.com')
            && str_contains($prompt, '0800');
    });
});

test('candidate details are filled from the resume only when empty', function () {
    $application = parsedApplication(['full_name' => null, 'email' => 'kept@example.com', 'phone' => null]);
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    expect($application->fresh()->full_name)->toBe('Jane Doe')
        ->and($application->fresh()->email)->toBe('kept@example.com')
        ->and($application->fresh()->phone)->toBe('0812345');
});

test('missing optional fields do not fail a screening', function () {
    $application = parsedApplication();
    aiReply(json_encode(['score' => 40, 'recommendation' => 'review', 'summary' => 'Okay.', 'strengths' => [], 'gaps' => ['Thin']]));

    app()->call([new ScreenApplication($application), 'handle']);

    $screening = $application->aiScreenings()->sole();

    expect($screening->status)->toBe('success')
        ->and($screening->experience_years)->toBeNull()
        ->and($screening->education_level)->toBeNull()
        ->and($screening->candidate_skills)->toBe([]);
});

test('an invalid reply fails the screening but keeps the raw markdown', function (string $reply) {
    $application = parsedApplication();
    aiReply($reply);

    expect(fn () => app()->call([new ScreenApplication($application), 'handle']))->toThrow(RuntimeException::class);

    $screening = $application->aiScreenings()->sole();

    expect($screening->status)->toBe('failed')
        ->and($screening->error_message)->not->toBeEmpty()
        ->and($screening->summaryMarkdown())->toBe($reply);
})->with([
    'not json' => 'Sorry, I cannot help.',
    'score out of range' => fn () => validReply(['score' => 150]),
    'unknown recommendation' => fn () => validReply(['recommendation' => 'maybe']),
    'missing gaps' => fn () => json_encode(['score' => 50, 'recommendation' => 'review', 'summary' => 'x', 'strengths' => []]),
]);

test('a reply cut off by the token limit fails with a clear reason', function () {
    $application = parsedApplication();
    Http::fake(['https://openrouter.ai/api/v1/chat/completions' => Http::response([
        'model' => 'openai/gpt-4o-mini',
        'choices' => [['message' => ['content' => '{"candidate": {"full_name": "Jane'], 'finish_reason' => 'length']],
    ])]);

    expect(fn () => app()->call([new ScreenApplication($application), 'handle']))->toThrow(RuntimeException::class);

    expect($application->aiScreenings()->sole()->error_message)->toBe('The AI reply was cut off because it reached the token limit.');
});

test('screening leaves reasoning models room to think before they answer', function () {
    $application = parsedApplication();
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    Http::assertSent(fn (Request $request) => $request['max_tokens'] >= 8000);
});

test('a company without an ai provider is marked failed without retrying', function () {
    $application = parsedApplication(withProvider: false);
    $job = new ScreenApplication($application);

    app()->call([$job, 'handle']);

    expect($application->fresh()->status)->toBe('failed')
        ->and($application->fresh()->latest_ai_status)->toBe('failed');
    Http::assertNothingSent();
});

test('screening only starts when the user triggers it, for parsed applications of that job', function () {
    Queue::fake();
    $user = User::factory()->create(['role' => 'hr']);
    AiProviderSetting::factory()->for($user->company)->forProvider('openrouter', 'openai/gpt-4o-mini')->create();
    $job = JobPosting::factory()->for($user->company)->create();

    $ready = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'queued']);
    ApplicationDocument::factory()->for($ready)->create(['parsing_status' => 'success', 'parsed_text' => 'CV text']);
    $unparsed = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'failed']);
    ApplicationDocument::factory()->for($unparsed)->create(['parsing_status' => 'failed']);
    $scored = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'scored']);
    ApplicationDocument::factory()->for($scored)->create(['parsing_status' => 'success', 'parsed_text' => 'CV text']);

    $this->actingAs($user)->post(route('job-postings.screening.store', $job))
        ->assertRedirectToRoute('job-postings.show', $job)->assertSessionHas('status');

    Queue::assertPushed(ScreenApplication::class, 1);
    Queue::assertPushed(ScreenApplication::class, fn (ScreenApplication $queued) => $queued->application->is($ready));
    expect($ready->fresh()->status)->toBe('analyzing');

    $this->actingAs($user)->post(route('job-postings.screening.store', $job));
    Queue::assertPushed(ScreenApplication::class, 1);
});

test('screening cannot start without an ai provider or for another company', function () {
    Queue::fake();
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $foreign = JobPosting::factory()->create();

    $this->actingAs($user)->post(route('job-postings.screening.store', $job))->assertSessionHasErrors('screening');
    $this->actingAs($user)->post(route('job-postings.screening.store', $foreign))->assertForbidden();

    Queue::assertNothingPushed();
});

test('only the selected applications are screened', function () {
    Queue::fake();
    $user = User::factory()->create(['role' => 'hr']);
    AiProviderSetting::factory()->for($user->company)->forProvider('openrouter', 'openai/gpt-4o-mini')->create();
    $job = JobPosting::factory()->for($user->company)->create();

    [$first, $second] = collect(range(1, 2))->map(function () use ($user, $job) {
        $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'queued']);
        ApplicationDocument::factory()->for($application)->create(['parsing_status' => 'success', 'parsed_text' => 'CV text']);

        return $application;
    })->all();

    $this->actingAs($user)->post(route('job-postings.screening.store', $job), ['application_ids' => [$first->id]]);

    Queue::assertPushed(ScreenApplication::class, 1);
    Queue::assertPushed(ScreenApplication::class, fn (ScreenApplication $queued) => $queued->application->is($first));
    expect($second->fresh()->status)->toBe('queued');
});

test('the job page lists candidates with selection checkboxes', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'queued', 'full_name' => 'Jane Doe']);
    ApplicationDocument::factory()->for($application)->create(['parsing_status' => 'success', 'parsed_text' => 'CV text']);

    $this->actingAs($user)->get(route('job-postings.show', $job))
        ->assertOk()->assertSee('Jane Doe')->assertSee('name="application_ids[]"', false)->assertSee('Run AI on selected');
});

test('the candidate page shows the screening result and the raw markdown', function () {
    Storage::fake('local');
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'scored', 'full_name' => 'Jane Doe']);
    $screening = AiScreening::factory()->create([
        'application_id' => $application->id,
        'job_id' => $job->id,
        'status' => 'success',
        'match_score' => 82,
        'recommendation' => 'shortlist',
        'parsed_response' => ['summary' => 'Strong Laravel background.', 'strengths' => ['APIs'], 'gaps' => ['No Docker']],
        'matched_skills' => ['PHP'],
    ]);
    Storage::disk('local')->put($screening->summaryPathForStorage(), '<script>alert(1)</script> raw reply');
    $screening->update(['summary_path' => $screening->summaryPathForStorage()]);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertSee('Jane Doe')->assertSee('82')->assertSee('Strong Laravel background.')
        ->assertSee('APIs')->assertSee('No Docker')->assertSee('shortlist')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; raw reply', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('the candidate page shows a failed screening reason', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'failed']);
    AiScreening::factory()->create(['application_id' => $application->id, 'job_id' => $job->id, 'status' => 'failed', 'error_message' => 'The provider rejected the API key.']);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()->assertSee('The provider rejected the API key.');
});

test('the candidate page shows a failed attempt as retrying while screening is still running', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'analyzing']);
    AiScreening::factory()->create(['application_id' => $application->id, 'job_id' => $job->id, 'status' => 'failed', 'error_message' => 'The provider returned an empty response.']);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertSee('The provider returned an empty response.')
        ->assertSee('It will be tried again automatically.')
        ->assertDontSee('The last AI screening failed');
});

test('the candidate page shows a running screening without an error', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'analyzing']);
    AiScreening::factory()->create(['application_id' => $application->id, 'job_id' => $job->id, 'status' => 'running']);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertSee('AI screening is running.')
        ->assertDontSee('failed');
});

test('the candidate page is limited to the same company and the same job', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $otherJob = JobPosting::factory()->for($user->company)->create();
    $foreign = JobPosting::factory()->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id]);
    $foreignApplication = Application::factory()->create(['company_id' => $foreign->company_id, 'job_id' => $foreign->id]);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$otherJob, $application]))->assertNotFound();
    $this->actingAs($user)->get(route('job-postings.candidates.show', [$foreign, $foreignApplication]))->assertForbidden();
});

test('a scored candidate can be selected again but is skipped by run on all', function () {
    Queue::fake();
    $user = User::factory()->create(['role' => 'hr']);
    AiProviderSetting::factory()->for($user->company)->forProvider('openrouter', 'openai/gpt-4o-mini')->create();
    $job = JobPosting::factory()->for($user->company)->create();
    $scored = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'scored']);
    ApplicationDocument::factory()->for($scored)->create(['parsing_status' => 'success', 'parsed_text' => 'CV text']);
    $fresh = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'received']);
    ApplicationDocument::factory()->for($fresh)->create(['parsing_status' => 'success', 'parsed_text' => 'CV text']);

    $this->actingAs($user)->post(route('job-postings.screening.store', $job));
    Queue::assertPushed(ScreenApplication::class, 1);
    Queue::assertPushed(ScreenApplication::class, fn (ScreenApplication $queued) => $queued->application->is($fresh));

    $this->actingAs($user)->post(route('job-postings.screening.store', $job), ['application_ids' => [$scored->id]]);
    Queue::assertPushed(ScreenApplication::class, fn (ScreenApplication $queued) => $queued->application->is($scored));
});

test('the prompt carries every parsed document of the candidate and skips failed ones', function () {
    $application = parsedApplication();
    ApplicationDocument::factory()->for($application)->sheetRow("Name: Jane Doe\nExpected salary: 15 million")->create();
    ApplicationDocument::factory()->for($application)->create([
        'type' => 'cover_letter',
        'file_name' => 'Motivation Letter',
        'parsing_status' => 'success',
        'parsed_text' => 'I want to join because of your open source work.',
    ]);
    ApplicationDocument::factory()->for($application)->linked()->create(['parsing_status' => 'failed', 'error_message' => 'private']);
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    Http::assertSent(function (Request $request) {
        $prompt = collect($request['messages'])->pluck('content')->implode("\n");
        $form = strpos($prompt, '=== APPLICATION FORM DATA (candidates.csv row 2) ===');
        $resume = strpos($prompt, '=== RESUME (resume.pdf) ===');
        $letter = strpos($prompt, '=== COVER LETTER (Motivation Letter) ===');

        return $form !== false && $form < $resume && $resume < $letter
            && str_contains($prompt, 'Expected salary: 15 million')
            && str_contains($prompt, 'Senior PHP developer')
            && str_contains($prompt, 'open source work')
            && ! str_contains($prompt, 'private');
    });

    expect($application->aiScreenings()->sole()->document->type)->toBe('resume')
        ->and($application->fresh()->status)->toBe('scored');
});

test('google form answers come first in the prompt as application form data', function () {
    $application = parsedApplication();
    ApplicationDocument::factory()->for($application)->create([
        'type' => 'form_response',
        'file_name' => 'Google Form response DjTRdXjE',
        'parsing_status' => 'success',
        'parsed_text' => 'Motivasi melamar: ingin belajar Laravel',
    ]);
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    Http::assertSent(function (Request $request) {
        $prompt = collect($request['messages'])->pluck('content')->implode("\n");
        $form = strpos($prompt, '=== APPLICATION FORM DATA (Google Form response DjTRdXjE) ===');

        return $form !== false && $form < strpos($prompt, '=== RESUME (resume.pdf) ===');
    });
});

test('a long document does not push the other documents out of the prompt', function () {
    $application = parsedApplication();
    $application->documents()->update(['parsed_text' => str_repeat('resume ', 10_000)]);
    ApplicationDocument::factory()->for($application)->create([
        'type' => 'cover_letter',
        'parsing_status' => 'success',
        'parsed_text' => 'Short cover letter ends here.',
    ]);

    $text = $application->combinedDocumentText(1_000);

    expect(mb_strlen($text))->toBeLessThanOrEqual(1_000)
        ->and($text)->toContain('Short cover letter ends here.');
});

test('a screening stores the candidate profile so the chat can filter on experience', function () {
    $application = parsedApplication();
    aiReply(validReply([
        'experience_years' => 6,
        'education_level' => 'bachelor',
        'candidate_skills' => ['PHP', 'Laravel', 'Docker'],
    ]));

    app()->call([new ScreenApplication($application), 'handle']);

    $screening = $application->aiScreenings()->sole();

    expect($screening->experience_years)->toBe(6)
        ->and($screening->education_level)->toBe('bachelor')
        ->and($screening->candidate_skills)->toBe(['PHP', 'Laravel', 'Docker']);

    $retriever = app(CandidateRetriever::class);

    expect($retriever->query($application->company, new CandidateSearchFilters(minExperienceYears: 5))->pluck('id')->all())->toBe([$application->id])
        ->and($retriever->query($application->company, new CandidateSearchFilters(minExperienceYears: 7))->exists())->toBeFalse();
});

test('the prompt asks the AI for the candidate profile fields', function () {
    $application = parsedApplication();
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    Http::assertSent(function (Request $request) {
        $prompt = collect($request['messages'])->pluck('content')->implode("\n");

        return str_contains($prompt, '"experience_years"')
            && str_contains($prompt, '"education_level"')
            && str_contains($prompt, '"candidate_skills"');
    });
});

test('untrusted profile fields from the AI are normalised or dropped', function (array $profile, ?int $experienceYears, ?string $educationLevel) {
    $application = parsedApplication();
    aiReply(validReply($profile));

    app()->call([new ScreenApplication($application), 'handle']);

    $screening = $application->aiScreenings()->sole();

    expect($screening->status)->toBe('success')
        ->and($screening->experience_years)->toBe($experienceYears)
        ->and($screening->education_level)->toBe($educationLevel);
})->with([
    'numeric string years' => [['experience_years' => '4'], 4, null],
    'fractional years are floored' => [['experience_years' => 5.9], 5, null],
    'negative years' => [['experience_years' => -1], null, null],
    'years above 60' => [['experience_years' => 99], null, null],
    'words instead of years' => [['experience_years' => 'many'], null, null],
    'education with case and spaces' => [['education_level' => 'Bachelor '], null, 'bachelor'],
    'unknown education level' => [['education_level' => 'PhD'], null, null],
]);

test('screening succeeds with Senopati ITS AI even when reasoning blocks contain braces', function () {
    $application = parsedApplication();
    $application->company->aiProviderSettings()->delete();
    AiProviderSetting::factory()->for($application->company)->forProvider('senopati', 'qwen3:14b')->create([
        'api_key' => 'senopati-its-secret',
    ]);

    Http::fake([
        'https://senopati.lab-alpro.com/llm-gateway/v1/chat/completions' => Http::response([
            'model' => 'qwen3:14b',
            'choices' => [[
                'message' => [
                    'content' => "<think>Drafting {\"score\": 10} scratchpad first...</think>\n".validReply(['score' => 88]),
                ],
            ]],
        ]),
    ]);

    app()->call([new ScreenApplication($application), 'handle']);

    $screening = $application->aiScreenings()->sole();
    expect($screening->status)->toBe('success')
        ->and($screening->match_score)->toBe(88)
        ->and($screening->model_name)->toBe('qwen3:14b')
        ->and($screening->pipeline_trace[1]['reasoning'] ?? null)->toBe('Drafting {"score": 10} scratchpad first...');
});

test('screening records the 3-stage multi-agent pipeline trace on success', function () {
    $application = parsedApplication();
    aiReply(validReply());

    app()->call([new ScreenApplication($application), 'handle']);

    $screening = $application->aiScreenings()->sole();

    expect($screening->pipeline_trace)->toHaveCount(3)
        ->and(array_column($screening->pipeline_trace, 'agent'))->toBe([
            'ResumeParserAgent',
            'CandidateScoringAgent',
            'HiringRecommendationAgent',
        ])
        ->and(array_column($screening->pipeline_trace, 'status'))->toBe(['success', 'success', 'success'])
        ->and($screening->pipeline_trace[0]['duration_ms'])->toBeInt()
        ->and($screening->pipeline_trace[1]['duration_ms'])->toBeInt()
        ->and($screening->pipeline_trace[2]['duration_ms'])->toBeInt();
});

test('screening marks the failing stage in pipeline_trace when AI synthesis fails', function () {
    $failing = parsedApplication();
    aiReply('not valid json');

    expect(fn () => app()->call([new ScreenApplication($failing), 'handle']))->toThrow(RuntimeException::class);

    $failedTrace = $failing->aiScreenings()->sole()->pipeline_trace;

    expect($failedTrace)->toHaveCount(3)
        ->and($failedTrace[0]['status'])->toBe('success')
        ->and($failedTrace[1]['status'])->toBe('success')
        ->and($failedTrace[2]['status'])->toBe('failed');
});

test('job analyzer and candidate detail pages render live and completed multi-agent pipeline traces', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company, 'company')->create(['title' => 'Backend Engineer']);
    $application = Application::factory()->create([
        'company_id' => $user->company_id,
        'job_id' => $job->id,
        'full_name' => 'Rina Pratama',
        'status' => 'analyzing',
    ]);
    $screening = AiScreening::factory()->create([
        'application_id' => $application->id,
        'job_id' => $job->id,
        'status' => 'running',
        'pipeline_trace' => [
            [
                'key' => 'resume_parser',
                'agent' => 'ResumeParserAgent',
                'tool' => 'parse_documents',
                'label' => 'Ekstraksi & konsolidasi dokumen CV',
                'status' => 'success',
                'duration_ms' => 14,
                'summary' => '1 dokumen berhasil dikonsolidasi',
            ],
            [
                'key' => 'candidate_scoring',
                'agent' => 'CandidateScoringAgent',
                'tool' => 'evaluate_rubric',
                'label' => 'Evaluasi kecocokan terhadap kriteria lowongan',
                'status' => 'running',
                'duration_ms' => null,
                'summary' => 'Menjalankan evaluasi AI...',
            ],
            [
                'key' => 'hiring_recommendation',
                'agent' => 'HiringRecommendationAgent',
                'tool' => 'synthesize_recommendation',
                'label' => 'Sintesis skor, skill gap & rekomendasi HR',
                'status' => 'pending',
                'duration_ms' => null,
                'summary' => 'Menunggu tahap sebelumnya',
            ],
        ],
    ]);

    $this->actingAs($user)->get(route('job-postings.show', $job))
        ->assertOk()
        ->assertSee('data-poll', false)
        ->assertSee('Analyzing · Evaluating')
        ->assertDontSee('Worked for');

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertSee('data-poll', false)
        ->assertSee('Analyzing · Evaluating')
        ->assertSee('Analyzing candidate')
        ->assertSee('evaluate_rubric');

    $application->update(['status' => 'scored', 'latest_match_score' => 86]);
    $screening->update([
        'status' => 'success',
        'match_score' => 86,
        'recommendation' => 'shortlist',
        'duration_ms' => 14000,
        'pipeline_trace' => [
            ['key' => 'resume_parser', 'agent' => 'ResumeParserAgent', 'tool' => 'parse_documents', 'status' => 'success', 'duration_ms' => 12, 'summary' => 'Consolidated 1 document.'],
            [
                'key' => 'candidate_scoring',
                'agent' => 'CandidateScoringAgent',
                'tool' => 'evaluate_rubric',
                'status' => 'success',
                'duration_ms' => 920,
                'summary' => 'Evaluation completed.',
                'reasoning' => 'Okay, let me review Laravel experience carefully. Strong match overall.',
            ],
            ['key' => 'hiring_recommendation', 'agent' => 'HiringRecommendationAgent', 'tool' => 'synthesize_recommendation', 'status' => 'success', 'duration_ms' => 8, 'summary' => 'Score 86/100 (shortlist).'],
        ],
    ]);

    $this->actingAs($user)->get(route('job-postings.show', $job))
        ->assertOk()
        ->assertSee('Scored')
        ->assertDontSee('Worked for 14s');

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertSee('Worked for 14s')
        ->assertSee('synthesize_recommendation')
        ->assertSee('Let me review Laravel experience carefully');
});
