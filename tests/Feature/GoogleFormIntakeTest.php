<?php

use App\Jobs\DownloadLinkedDocument;
use App\Jobs\ParseApplicationDocument;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake('r2');
    config(['filesystems.intake_disk' => 'r2']);
    Queue::fake();
    Http::preventStrayRequests();
    $this->user = User::factory()->create(['role' => 'hr']);
    $this->job = JobPosting::factory()->for($this->user->company)->create();
    $this->token = $this->job->connectGoogleForm();
});

function formResponse(array $overrides = []): array
{
    return array_merge([
        'response_id' => '2_ABaOnudExampleResponse0001',
        'respondent_email' => 'jane@example.com',
        'answers' => [
            ['question' => 'Full name', 'answer' => 'Jane Doe'],
            ['question' => 'Years of experience', 'answer' => '5'],
            ['question' => 'Skills', 'answer' => 'Laravel, Vue'],
        ],
        'files' => [],
    ], $overrides);
}

function sendFormResponse(array $payload, ?string $token): TestResponse
{
    $headers = $token === null ? [] : ['Authorization' => "Bearer {$token}"];

    return test()->postJson(route('webhooks.google-form'), $payload, $headers);
}

function uploadedPdf(string $question = 'Upload your CV', string $name = 'jane-cv.pdf'): array
{
    return ['question' => $question, 'name' => $name, 'mime_type' => 'application/pdf', 'content' => base64_encode("%PDF-1.4\n{$name}")];
}

test('a response without a valid token is unauthorized', function (?string $token) {
    sendFormResponse(formResponse(), $token)->assertUnauthorized()->assertJsonStructure(['message']);

    expect(Application::count())->toBe(0);
})->with([
    'missing' => [null],
    'wrong' => ['not-the-token'],
]);

test('a posting that is not open refuses responses', function (string $status) {
    $this->job->update(['status' => $status]);

    sendFormResponse(formResponse(), $this->token)
        ->assertStatus(409)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, $status));

    expect(Application::count())->toBe(0);
})->with(['draft', 'closed']);

test('the answers of a response become a candidate that is ready for screening', function () {
    sendFormResponse(formResponse(), $this->token)
        ->assertCreated()
        ->assertExactJson(['created' => 1, 'duplicates' => 0, 'retried' => 0, 'rejected' => []]);

    $application = Application::sole();
    $document = $application->documents->sole();

    expect($application->full_name)->toBe('Jane Doe')
        ->and($application->email)->toBe('jane@example.com')
        ->and($application->source)->toBe('google_form')
        ->and($application->status)->toBe('queued')
        ->and($application->job_id)->toBe($this->job->id)
        ->and($document->type)->toBe('form_response')
        ->and($document->parsing_status)->toBe('success')
        ->and($document->parsed_text)->toBe("Full name: Jane Doe\nYears of experience: 5\nSkills: Laravel, Vue")
        ->and(ActivityLog::sole()->user_id)->toBeNull();

    Queue::assertNothingPushed();
});

test('the respondent email is preferred over an email typed into an answer', function () {
    sendFormResponse(formResponse([
        'respondent_email' => 'signed-in@example.com',
        'answers' => [['question' => 'Contact email', 'answer' => 'typed@example.com']],
    ]), $this->token)->assertCreated();

    expect(Application::sole()->email)->toBe('signed-in@example.com');

    sendFormResponse(formResponse([
        'response_id' => 'another-response',
        'respondent_email' => null,
        'answers' => [['question' => 'Contact email', 'answer' => 'typed@example.com']],
    ]), $this->token)->assertCreated();

    expect(Application::latest('id')->first()->email)->toBe('typed@example.com');
});

test('an uploaded pdf is stored as a document and parsed', function () {
    sendFormResponse(formResponse(['files' => [uploadedPdf()]]), $this->token)->assertCreated();

    $application = Application::sole();
    $resume = $application->documents->firstWhere('type', 'resume');

    expect($application->status)->toBe('parsing')
        ->and($application->documents)->toHaveCount(2)
        ->and($resume->file_name)->toBe('jane-cv.pdf')
        ->and($resume->parsing_status)->toBe('pending')
        ->and(Storage::disk('r2')->get($resume->file_path))->toBe("%PDF-1.4\njane-cv.pdf");

    Queue::assertPushed(ParseApplicationDocument::class, fn (ParseApplicationDocument $job): bool => $job->document->is($resume));
    Queue::assertPushed(ParseApplicationDocument::class, 1);
});

test('a file that is not a pdf is rejected while the candidate is still created', function (array $file) {
    $response = sendFormResponse(formResponse(['files' => [$file]]), $this->token)->assertCreated();

    expect($response->json('rejected'))->toHaveCount(1)
        ->and($response->json('rejected.0'))->toContain($file['name'])
        ->and(Application::sole()->documents->pluck('type')->all())->toBe(['form_response']);

    Queue::assertNotPushed(ParseApplicationDocument::class);
})->with([
    'image' => [['question' => 'Photo', 'name' => 'photo.png', 'mime_type' => 'image/png', 'content' => base64_encode("\x89PNG\r\n")]],
    'invalid base64' => [['question' => 'CV', 'name' => 'cv.pdf', 'mime_type' => 'application/pdf', 'content' => '%%% not base64 %%%']],
]);

test('the same response sent again creates one candidate', function () {
    $payload = formResponse(['files' => [uploadedPdf()]]);

    sendFormResponse($payload, $this->token)->assertCreated();
    sendFormResponse([...$payload, 'answers' => [['question' => 'Full name', 'answer' => 'Jane D.']]], $this->token)
        ->assertOk()
        ->assertJson(['created' => 0, 'duplicates' => 1]);

    expect(Application::count())->toBe(1)
        ->and(Application::sole()->full_name)->toBe('Jane Doe')
        ->and(Storage::disk('r2')->allFiles())->toHaveCount(2);
});

test('a google drive link in an answer is downloaded as a document', function () {
    sendFormResponse(formResponse(['answers' => [
        ['question' => 'Name', 'answer' => 'Jane Doe'],
        ['question' => 'Portfolio link', 'answer' => 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStA/view?usp=sharing'],
    ]]), $this->token)->assertCreated();

    $linked = Application::sole()->documents->whereNotNull('source_url')->sole();

    expect($linked->type)->toBe('portfolio')
        ->and($linked->source_url)->toBe('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStA/view');

    Queue::assertPushed(DownloadLinkedDocument::class, 1);
});

test('an invalid payload is answered with json validation errors', function () {
    sendFormResponse([
        'respondent_email' => 'not-an-email',
        'answers' => [['question' => 'Name', 'answer' => str_repeat('a', 20001)]],
        'files' => array_fill(0, 6, uploadedPdf()),
    ], $this->token)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['response_id', 'respondent_email', 'answers.0.answer', 'files']);

    $this->post(route('webhooks.google-form'), ['answers' => []], ['Authorization' => "Bearer {$this->token}"])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['response_id']);

    expect(Application::count())->toBe(0);
});

test('the webhook is not blocked by csrf protection', function () {
    $this->app->singleton(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $this->actingAs($this->user)->post(route('job-postings.google-form.store', $this->job))->assertStatus(419);

    $this->post(route('webhooks.google-form'), formResponse(), ['Authorization' => "Bearer {$this->token}"])->assertCreated();
});

test('only managers of the posting can connect or disconnect a google form', function () {
    $outsider = User::factory()->create(['role' => 'hr']);
    $viewer = User::factory()->create(['role' => 'viewer', 'company_id' => $this->user->company_id]);

    foreach ([$outsider, $viewer] as $forbidden) {
        $this->actingAs($forbidden)->post(route('job-postings.google-form.store', $this->job))->assertForbidden();
        $this->actingAs($forbidden)->delete(route('job-postings.google-form.destroy', $this->job))->assertForbidden();
    }

    $this->post(route('webhooks.google-form'), formResponse(), ['Authorization' => "Bearer {$this->token}"])->assertCreated();
});

test('generating a token stores only its hash and shows the token once', function () {
    $this->job->disconnectGoogleForm();

    $response = $this->actingAs($this->user)
        ->post(route('job-postings.google-form.store', $this->job))
        ->assertRedirectToRoute('job-postings.show', $this->job)
        ->assertSessionHas('google_form_token');

    $token = session('google_form_token');
    $storedHash = $this->job->fresh()->google_form_token_hash;

    expect($token)->toHaveLength(48)
        ->and($storedHash)->toBe(hash('sha256', $token))
        ->and($this->job->fresh()->toArray())->not->toHaveKey('google_form_token_hash');

    $this->actingAs($this->user)->get(route('job-postings.show', $this->job))
        ->assertOk()
        ->assertSee($token)
        ->assertSee(route('webhooks.google-form'), false)
        ->assertSee('function onFormSubmit(e)', false)
        ->assertSeeInOrder(['id="connect-google-form"', 'data-open-on-load'], false);

    $this->actingAs($this->user)->get(route('job-postings.show', $this->job))
        ->assertOk()
        ->assertDontSee($token)
        ->assertSee('Connected');
});

test('regenerating the token stops the old one from working', function () {
    $this->actingAs($this->user)->post(route('job-postings.google-form.store', $this->job));
    $newToken = session('google_form_token');

    sendFormResponse(formResponse(), $this->token)->assertUnauthorized();
    sendFormResponse(formResponse(), $newToken)->assertCreated();
});

test('disconnecting the form stops its token from working', function () {
    $this->actingAs($this->user)
        ->delete(route('job-postings.google-form.destroy', $this->job))
        ->assertRedirectToRoute('job-postings.show', $this->job);

    expect($this->job->fresh()->hasGoogleForm())->toBeFalse();

    sendFormResponse(formResponse(), $this->token)->assertUnauthorized();
});
