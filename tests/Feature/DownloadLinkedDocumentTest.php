<?php

use App\Jobs\DownloadLinkedDocument;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Services\Intake\Adapters\PdfIntakeAdapter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake('r2');
    config(['filesystems.intake_disk' => 'r2']);
    Http::preventStrayRequests();
    $this->application = Application::factory()->create(['status' => 'parsing']);
    $this->document = ApplicationDocument::factory()->for($this->application)->linked('1AbCdEfGhIjKlMnOpQrStUv')->create();
});

const DRIVE_DOWNLOAD_URL = 'https://drive.google.com/uc?export=download&id=1AbCdEfGhIjKlMnOpQrStUv';

test('a public pdf is stored, parsed and makes the application ready for screening', function () {
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response(fakePdfContent('Jane Doe Laravel'), 200, ['Content-Disposition' => 'attachment; filename="jane-cv.pdf"'])]);

    DownloadLinkedDocument::dispatchSync($this->document);

    $document = $this->document->fresh();

    expect($document->parsing_status)->toBe('success')
        ->and($document->parsed_text)->toContain('Jane Doe Laravel')
        ->and($document->origin_name)->toBe('jane-cv.pdf')
        ->and($document->mime_type)->toBe('application/pdf')
        ->and($this->application->fresh()->status)->toBe('queued');

    Storage::disk('r2')->assertExists($document->file_path);
    Http::assertSentCount(1);
});

test('a private file answers with a sign-in page and only that document fails', function () {
    ApplicationDocument::factory()->for($this->application)->sheetRow()->create();
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response('<!DOCTYPE html><html>Sign in</html>')]);

    DownloadLinkedDocument::dispatchSync($this->document);

    expect($this->document->fresh()->parsing_status)->toBe('failed')
        ->and($this->document->fresh()->error_message)->toBe(DownloadLinkedDocument::INACCESSIBLE_MESSAGE)
        ->and($this->application->fresh()->status)->toBe('queued')
        ->and(Storage::disk('r2')->allFiles())->toBeEmpty();
});

test('the application fails when no document has any text', function () {
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response('', 404)]);

    DownloadLinkedDocument::dispatchSync($this->document);

    expect($this->document->fresh()->parsing_status)->toBe('failed')
        ->and($this->application->fresh()->status)->toBe('failed');
});

test('the application keeps waiting while another document is still pending', function () {
    ApplicationDocument::factory()->for($this->application)->linked('1ZzZzZzZzZzZzZzZzZzZzZz')->create();
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response('<html></html>')]);

    DownloadLinkedDocument::dispatchSync($this->document);

    expect($this->application->fresh()->status)->toBe('parsing');
});

test('a file above the size limit is rejected', function () {
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response('%PDF-1.4'.str_repeat('0', PdfIntakeAdapter::MAX_PDF_BYTES))]);

    DownloadLinkedDocument::dispatchSync($this->document);

    expect($this->document->fresh()->parsing_status)->toBe('failed')
        ->and($this->document->fresh()->error_message)->toContain('20 MB')
        ->and(Storage::disk('r2')->allFiles())->toBeEmpty();
});

test('rate limits and server errors are thrown so the queue retries them', function (int $status) {
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response('', $status)]);

    expect(fn () => (new DownloadLinkedDocument($this->document))->handle())->toThrow(RequestException::class);
    expect($this->document->fresh()->parsing_status)->toBe('pending');
})->with([429, 503]);

test('exhausted retries mark the document as failed instead of leaving the application parsing', function () {
    (new DownloadLinkedDocument($this->document))->failed(new RuntimeException('timeout'));

    expect($this->document->fresh()->parsing_status)->toBe('failed')
        ->and($this->application->fresh()->status)->toBe('failed');
});

test('a document whose source is not a drive file is failed without any request', function () {
    $this->document->update(['source_url' => 'https://evil.example.com/cv.pdf']);

    DownloadLinkedDocument::dispatchSync($this->document);

    expect($this->document->fresh()->parsing_status)->toBe('failed');
    Http::assertNothingSent();
});

test('a later download does not move an already scored application backwards', function () {
    $this->application->update(['status' => 'scored']);
    Http::fake([DRIVE_DOWNLOAD_URL => Http::response(fakePdfContent('Late CV'))]);

    DownloadLinkedDocument::dispatchSync($this->document);

    expect($this->document->fresh()->parsing_status)->toBe('success')
        ->and($this->application->fresh()->status)->toBe('scored');
});
