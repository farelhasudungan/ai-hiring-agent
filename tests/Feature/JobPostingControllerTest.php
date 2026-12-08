<?php

use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

function companyUser(string $role = 'hr'): User
{
    return User::factory()->create(['role' => $role]);
}

function validJobPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Backend Engineer',
        'department' => 'Engineering',
        'location' => 'Jakarta',
        'status' => 'open',
        'description' => 'Build APIs.',
        'requirements' => 'Experience with Laravel.',
        'required_skills' => 'PHP, Laravel,  MySQL, PHP',
        'nice_to_have' => "Docker\nRedis",
        'min_experience_years' => 3,
    ], $overrides);
}

test('guests are redirected to login', function () {
    $this->get(route('job-postings.index'))->assertRedirectToRoute('login');
    $this->post(route('job-postings.store'), validJobPayload())->assertRedirectToRoute('login');
});

test('index lists only postings of the user company and filters by status', function () {
    $user = companyUser('viewer');
    JobPosting::factory()->for($user->company)->create(['title' => 'Mine Open', 'status' => 'open']);
    JobPosting::factory()->for($user->company)->create(['title' => 'Mine Draft', 'status' => 'draft']);
    JobPosting::factory()->create(['title' => 'Other Company']);

    $this->actingAs($user)->get(route('job-postings.index'))
        ->assertOk()->assertSee('Mine Open')->assertSee('Mine Draft')->assertDontSee('Other Company');

    $this->actingAs($user)->get(route('job-postings.index', ['status' => 'draft']))
        ->assertOk()->assertSee('Mine Draft')->assertDontSee('Mine Open');
});

test('users without a company cannot see job postings', function () {
    $user = User::factory()->withoutCompany()->create();

    $this->actingAs($user)->get(route('job-postings.index'))->assertForbidden();
});

test('hr can create a job posting scoped to their company with skills parsed', function () {
    $user = companyUser('hr');

    $this->actingAs($user)->post(route('job-postings.store'), validJobPayload(['company_id' => 999]))
        ->assertRedirect();

    $jobPosting = JobPosting::query()->sole();
    expect($jobPosting->company_id)->toBe($user->company_id)
        ->and($jobPosting->required_skills)->toBe(['PHP', 'Laravel', 'MySQL'])
        ->and($jobPosting->nice_to_have)->toBe(['Docker', 'Redis']);
});

test('viewers and interviewers cannot create, update, or delete', function (string $role) {
    $user = companyUser($role);
    $jobPosting = JobPosting::factory()->for($user->company)->create();

    $this->actingAs($user)->get(route('job-postings.create'))->assertForbidden();
    $this->actingAs($user)->post(route('job-postings.store'), validJobPayload())->assertForbidden();
    $this->actingAs($user)->put(route('job-postings.update', $jobPosting), validJobPayload())->assertForbidden();
    $this->actingAs($user)->delete(route('job-postings.destroy', $jobPosting))->assertForbidden();

    $this->assertDatabaseCount('job_postings', 1);
})->with(['viewer', 'interviewer']);

test('members can view a posting but not one from another company', function () {
    $user = companyUser('viewer');
    $own = JobPosting::factory()->for($user->company)->create(['title' => 'Own Role']);
    $other = JobPosting::factory()->create();

    $this->actingAs($user)->get(route('job-postings.show', $own))->assertOk()->assertSee('Own Role');
    $this->actingAs($user)->get(route('job-postings.show', $other))->assertForbidden();
});

test('creation validates input', function (array $overrides, string $field) {
    $this->actingAs(companyUser())->post(route('job-postings.store'), validJobPayload($overrides))
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('job_postings', 0);
})->with([
    'missing title' => [['title' => ''], 'title'],
    'bad status' => [['status' => 'archived'], 'status'],
    'missing description' => [['description' => ''], 'description'],
    'no skills' => [['required_skills' => ' , '], 'required_skills'],
    'negative experience' => [['min_experience_years' => -1], 'min_experience_years'],
]);

test('hr can update a posting', function () {
    $user = companyUser('admin');
    $jobPosting = JobPosting::factory()->for($user->company)->create();

    $this->actingAs($user)->get(route('job-postings.edit', $jobPosting))->assertOk();
    $this->actingAs($user)->put(route('job-postings.update', $jobPosting), validJobPayload(['title' => 'Updated', 'status' => 'closed']))
        ->assertRedirectToRoute('job-postings.show', $jobPosting);

    $this->assertDatabaseHas('job_postings', ['id' => $jobPosting->id, 'title' => 'Updated', 'status' => 'closed']);
});

test('users cannot update or delete another company posting', function () {
    $user = companyUser('admin');
    $other = JobPosting::factory()->create();

    $this->actingAs($user)->put(route('job-postings.update', $other), validJobPayload())->assertForbidden();
    $this->actingAs($user)->delete(route('job-postings.destroy', $other))->assertForbidden();

    $this->assertDatabaseHas('job_postings', ['id' => $other->id, 'title' => $other->title]);
});

test('the delete confirmation dialog warns how many applications will be removed', function () {
    $user = companyUser('hr');
    $jobPosting = JobPosting::factory()->for($user->company)->create(['title' => 'Backend Engineer']);
    Application::factory()->count(2)->create(['company_id' => $user->company_id, 'job_id' => $jobPosting->id]);

    $this->actingAs($user)->get(route('job-postings.show', $jobPosting))
        ->assertOk()
        ->assertSee('id="delete-job-posting"', false)
        ->assertSee('data-open-dialog="delete-job-posting"', false)
        ->assertSeeText('and its 2 applications, including their documents and AI screenings, will be removed.');

    $viewer = User::factory()->create(['company_id' => $user->company_id, 'role' => 'viewer']);

    $this->actingAs($viewer)->get(route('job-postings.show', $jobPosting))
        ->assertOk()
        ->assertDontSee('id="delete-job-posting"', false);
});

test('hr can delete a posting without applications', function () {
    $user = companyUser('hr');
    $jobPosting = JobPosting::factory()->for($user->company)->create();

    $this->actingAs($user)->delete(route('job-postings.destroy', $jobPosting))->assertRedirectToRoute('job-postings.index');

    $this->assertDatabaseMissing('job_postings', ['id' => $jobPosting->id]);
});

test('deleting a posting deletes its applications, documents, screenings and stored files', function () {
    Storage::fake('local');
    Storage::fake(config('filesystems.intake_disk'));
    $intakeDisk = Storage::disk(config('filesystems.intake_disk'));
    $user = companyUser('hr');
    $jobPosting = JobPosting::factory()->for($user->company)->create();
    $otherJob = JobPosting::factory()->for($user->company)->create();

    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $jobPosting->id]);
    $document = ApplicationDocument::factory()->for($application)->create(['file_path' => 'applications/1/resume.pdf']);
    $linkedDocument = ApplicationDocument::factory()->for($application)->linked()->create();
    $screening = AiScreening::factory()->create([
        'application_id' => $application->id,
        'job_id' => $jobPosting->id,
        'document_id' => $document->id,
        'summary_path' => 'screenings/1.md',
    ]);
    $intakeDisk->put('applications/1/resume.pdf', 'pdf');
    Storage::disk('local')->put('screenings/1.md', 'summary');

    $otherApplication = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $otherJob->id]);
    $otherDocument = ApplicationDocument::factory()->for($otherApplication)->create(['file_path' => 'applications/1/other.pdf']);
    $otherScreening = AiScreening::factory()->create([
        'application_id' => $otherApplication->id,
        'job_id' => $otherJob->id,
        'summary_path' => 'screenings/2.md',
    ]);
    $intakeDisk->put('applications/1/other.pdf', 'pdf');
    Storage::disk('local')->put('screenings/2.md', 'summary');

    $this->actingAs($user)->delete(route('job-postings.destroy', $jobPosting))
        ->assertRedirectToRoute('job-postings.index')
        ->assertSessionHas('status', 'Job posting deleted.');

    $this->assertDatabaseMissing('job_postings', ['id' => $jobPosting->id]);
    $this->assertDatabaseMissing('applications', ['id' => $application->id]);
    $this->assertDatabaseMissing('application_documents', ['id' => $document->id]);
    $this->assertDatabaseMissing('application_documents', ['id' => $linkedDocument->id]);
    $this->assertDatabaseMissing('ai_screenings', ['id' => $screening->id]);
    $intakeDisk->assertMissing('applications/1/resume.pdf');
    Storage::disk('local')->assertMissing('screenings/1.md');

    $this->assertDatabaseHas('applications', ['id' => $otherApplication->id]);
    $this->assertDatabaseHas('application_documents', ['id' => $otherDocument->id]);
    $this->assertDatabaseHas('ai_screenings', ['id' => $otherScreening->id]);
    $intakeDisk->assertExists('applications/1/other.pdf');
    Storage::disk('local')->assertExists('screenings/2.md');
});

test('the candidate list refreshes itself only while a candidate is parsing or analyzing', function (string $status, bool $polls) {
    $user = companyUser();
    $jobPosting = JobPosting::factory()->for($user->company)->create();
    Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $jobPosting->id, 'status' => 'scored']);
    Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $jobPosting->id, 'status' => $status]);

    $response = $this->actingAs($user)->get(route('job-postings.show', $jobPosting))->assertOk();

    $polls ? $response->assertSee('data-poll', false) : $response->assertDontSee('data-poll', false);
})->with([
    'parsing' => ['parsing', true],
    'analyzing' => ['analyzing', true],
    'queued' => ['queued', false],
    'failed' => ['failed', false],
    'shortlisted' => ['shortlisted', false],
]);
