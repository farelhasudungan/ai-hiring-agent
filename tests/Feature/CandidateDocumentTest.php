<?php

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['filesystems.intake_disk' => 'r2']);
    Storage::fake('r2');
});

test('the resume badge links to the stored file and opens it inline', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id]);
    $document = ApplicationDocument::factory()->create(['application_id' => $application->id, 'origin_name' => 'Jane CV.pdf']);
    Storage::disk('r2')->put($document->file_path, '%PDF-1.4 jane');
    $fileUrl = route('job-postings.candidates.documents.show', [$job, $application, $document]);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertSee('href="'.$fileUrl.'"', false);

    $response = $this->actingAs($user)->get($fileUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->streamedContent())->toBe('%PDF-1.4 jane')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline');
});

test('a document without a stored file is not linked', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id]);
    $document = ApplicationDocument::factory()->create(['application_id' => $application->id, 'file_path' => null, 'source_url' => 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStA/view']);

    $this->actingAs($user)->get(route('job-postings.candidates.show', [$job, $application]))
        ->assertOk()
        ->assertDontSee(route('job-postings.candidates.documents.show', [$job, $application, $document]), false);

    $this->actingAs($user)->get(route('job-postings.candidates.documents.show', [$job, $application, $document]))->assertNotFound();
});

test('a document is limited to its own candidate, job and company', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company)->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id]);
    $otherApplication = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id]);
    $document = ApplicationDocument::factory()->create(['application_id' => $application->id]);
    $foreign = JobPosting::factory()->create();
    $foreignApplication = Application::factory()->create(['company_id' => $foreign->company_id, 'job_id' => $foreign->id]);
    $foreignDocument = ApplicationDocument::factory()->create(['application_id' => $foreignApplication->id]);
    Storage::disk('r2')->put($document->file_path, '%PDF-1.4');

    $this->actingAs($user)->get(route('job-postings.candidates.documents.show', [$job, $otherApplication, $document]))->assertNotFound();
    $this->actingAs($user)->get(route('job-postings.candidates.documents.show', [$foreign, $foreignApplication, $foreignDocument]))->assertForbidden();
});
