<?php

use App\Jobs\DownloadLinkedDocument;
use App\Jobs\ParseApplicationDocument;
use App\Models\Application;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake('r2');
    config(['filesystems.intake_disk' => 'r2']);
    Queue::fake();
    Http::preventStrayRequests();
    $this->user = User::factory()->create(['role' => 'hr']);
    $this->job = JobPosting::factory()->for($this->user->company)->create();
});

function sheetUpload(string $content, string $name = 'candidates.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function driveFileUrl(string $suffix = 'A'): string
{
    return "https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrSt{$suffix}/view?usp=sharing";
}

test('guests are redirected to login', function () {
    $this->post(route('job-postings.intake.sheet', $this->job), [])->assertRedirectToRoute('login');
});

test('users from another company or without a manager role are forbidden', function () {
    $outsider = User::factory()->create(['role' => 'hr']);
    $viewer = User::factory()->create(['role' => 'viewer', 'company_id' => $this->user->company_id]);

    foreach ([$outsider, $viewer] as $forbidden) {
        $this->actingAs($forbidden)
            ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload("Name\nJane")])
            ->assertForbidden();
    }

    expect(Application::count())->toBe(0);
});

test('only csv files are accepted', function () {
    $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => UploadedFile::fake()->create('candidates.xlsx', 10)])
        ->assertJsonValidationErrors('sheet');
});

test('each row becomes a candidate that is ready for screening, whatever the columns are', function () {
    $csv = "Full Name,Email Address,Years of experience,Favourite stack\n"
        ."Jane Doe,jane@example.com,5,\"Laravel, Vue\"\n"
        ."\n"
        ."Budi Santoso,budi@example.com,3,Go\n";

    $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload($csv)])
        ->assertCreated()
        ->assertJson(['created' => 2, 'duplicates' => 0, 'retried' => 0, 'rejected' => []]);

    $jane = Application::where('email', 'jane@example.com')->sole();
    $document = $jane->documents->sole();

    expect($jane->full_name)->toBe('Jane Doe')
        ->and($jane->source)->toBe('sheet')
        ->and($jane->status)->toBe('queued')
        ->and($jane->job_id)->toBe($this->job->id)
        ->and($document->type)->toBe('sheet_row')
        ->and($document->parsing_status)->toBe('success')
        ->and($document->parsed_text)->toBe("Full Name: Jane Doe\nEmail Address: jane@example.com\nYears of experience: 5\nFavourite stack: Laravel, Vue");

    Queue::assertNothingPushed();
});

test('semicolon separated sheets with a byte order mark and unnamed columns are read', function () {
    $csv = "\xEF\xBB\xBFNama Lengkap;;Catatan\nSiti Aminah;siti@example.com;\"Baris satu\nbaris dua\"\n";

    $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload($csv)])
        ->assertJson(['created' => 1]);

    $application = Application::sole();

    expect($application->full_name)->toBe('Siti Aminah')
        ->and($application->email)->toBe('siti@example.com')
        ->and($application->documents->sole()->parsed_text)->toBe("Nama Lengkap: Siti Aminah\nColumn 2: siti@example.com\nCatatan: Baris satu\nbaris dua");
});

test('drive links in a row become separate documents that are downloaded before screening', function () {
    $csv = "Name,CV,Motivation Letter,Certificates,Website\n"
        .'Jane Doe,'.driveFileUrl('A').','.driveFileUrl('B').',"'.driveFileUrl('C').' '.driveFileUrl('D')."\",https://jane.example.com\n";

    $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload($csv)])
        ->assertJson(['created' => 1, 'rejected' => []]);

    $application = Application::sole();
    $linked = $application->documents->whereNotNull('source_url')->values();

    expect($application->status)->toBe('parsing')
        ->and($application->documents)->toHaveCount(5)
        ->and($linked->pluck('type')->all())->toBe(['resume', 'cover_letter', 'other', 'other'])
        ->and($linked->pluck('file_name')->all())->toBe(['CV', 'Motivation Letter', 'Certificates', 'Certificates'])
        ->and($linked->pluck('parsing_status')->unique()->all())->toBe(['pending'])
        ->and($linked->first()->source_url)->toBe('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStA/view')
        ->and($linked->first()->file_path)->toBeNull();

    Queue::assertPushed(DownloadLinkedDocument::class, 4);
    Queue::assertNotPushed(ParseApplicationDocument::class);
    expect($this->job->screenableApplications()->count())->toBe(0);
});

test('drive folders are reported and links to other hosts are never downloaded', function () {
    $csv = "Name,CV,Portfolio\nJane Doe,https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStA,https://evil.example.com/cv.pdf\n";

    $response = $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload($csv)])
        ->assertJson(['created' => 1]);

    expect($response->json('rejected'))->toHaveCount(1)
        ->and($response->json('rejected.0'))->toBe('candidates.csv row 2, CV: Google Drive folder links are not supported, link each file separately')
        ->and(Application::sole()->documents)->toHaveCount(1);

    Queue::assertNothingPushed();
});

test('importing the same row again skips it and retries its failed downloads', function () {
    $csv = "Name,CV,Portfolio\nJane Doe,".driveFileUrl('A').','.driveFileUrl('B')."\n";
    $url = route('job-postings.intake.sheet', $this->job);

    $this->actingAs($this->user)->postJson($url, ['sheet' => sheetUpload($csv)])->assertJson(['created' => 1]);

    $application = Application::sole();
    $application->documents()->where('type', 'resume')->update(['parsing_status' => 'failed', 'error_message' => 'private']);
    $application->documents()->where('type', 'portfolio')->update(['parsing_status' => 'success', 'parsed_text' => 'Portfolio', 'file_path' => 'applications/p.pdf']);
    $application->refreshIntakeStatus();

    $this->actingAs($this->user)->postJson($url, ['sheet' => sheetUpload($csv)])
        ->assertJson(['created' => 0, 'duplicates' => 1, 'retried' => 1]);

    $resume = $application->documents()->where('type', 'resume')->sole();

    expect(Application::count())->toBe(1)
        ->and($resume->parsing_status)->toBe('pending')
        ->and($resume->error_message)->toBeNull()
        ->and($application->fresh()->status)->toBe('parsing')
        ->and(Storage::disk('r2')->allFiles())->toHaveCount(1);

    Queue::assertPushed(DownloadLinkedDocument::class, 3);
});

test('the same row may be imported into a different job', function () {
    $otherJob = JobPosting::factory()->for($this->user->company)->create();
    $csv = "Name\nJane Doe\n";

    $this->actingAs($this->user)->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload($csv)]);
    $this->actingAs($this->user)->postJson(route('job-postings.intake.sheet', $otherJob), ['sheet' => sheetUpload($csv)])
        ->assertJson(['created' => 1]);

    expect(Application::count())->toBe(2);
});

test('a sheet without a header row is rejected', function () {
    $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload("\n")])
        ->assertJson(['created' => 0, 'rejected' => ['candidates.csv: the sheet is empty or has no header row']]);
});

test('a form upload redirects back to the job posting with a summary', function () {
    $this->actingAs($this->user)
        ->post(route('job-postings.intake.sheet', $this->job), ['sheet' => sheetUpload("Name\nJane Doe\n")])
        ->assertRedirectToRoute('job-postings.show', $this->job)
        ->assertSessionHas('status', '1 candidate(s) imported, 0 duplicate(s) skipped.');
});

test('the job posting page shows the sheet import form to managers only', function () {
    $viewer = User::factory()->create(['role' => 'viewer', 'company_id' => $this->user->company_id]);

    $this->actingAs($this->user)->get(route('job-postings.show', $this->job))
        ->assertOk()
        ->assertSee(route('job-postings.intake.sheet', $this->job), false)
        ->assertSee(asset('examples/candidates-example.csv'), false);
    $this->actingAs($viewer)->get(route('job-postings.show', $this->job))
        ->assertOk()->assertDontSee(route('job-postings.intake.sheet', $this->job), false);
});

test('rejected items reopen the dialog of the source they came from', function (string $source, string $openDialog, string $closedDialog) {
    $this->actingAs($this->user)
        ->withSession(['intake_rejected' => ['candidates.csv row 2, CV: unsupported link'], 'intake_source' => $source])
        ->get(route('job-postings.show', $this->job))
        ->assertOk()
        ->assertSee('candidates.csv row 2, CV: unsupported link')
        ->assertSeeInOrder(["id=\"{$openDialog}\"", 'data-open-on-load'], false)
        ->assertDontSee("id=\"{$closedDialog}\" aria-labelledby=\"{$closedDialog}-heading\" data-open-on-load", false);
})->with([
    'sheet' => ['sheet', 'upload-sheet', 'upload-pdf'],
    'pdf' => ['pdf', 'upload-pdf', 'upload-sheet'],
]);

test('the downloadable example sheet imports as documented', function () {
    $example = new UploadedFile(public_path('examples/candidates-example.csv'), 'candidates-example.csv', 'text/csv', null, true);

    $response = $this->actingAs($this->user)
        ->postJson(route('job-postings.intake.sheet', $this->job), ['sheet' => $example])
        ->assertJson(['created' => 4]);

    expect($response->json('rejected'))->toHaveCount(1)
        ->and(Application::where('email', 'budi.santoso@example.com')->sole()->documents->pluck('type')->all())->toBe(['sheet_row', 'resume', 'cover_letter'])
        ->and(Application::where('email', 'andi.wijaya@example.com')->sole()->status)->toBe('queued');

    Queue::assertPushed(DownloadLinkedDocument::class, 6);
});
