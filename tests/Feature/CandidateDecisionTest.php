<?php

use App\Jobs\ScreenApplication;
use App\Models\ActivityLog;
use App\Models\AiProviderSetting;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

/**
 * @return array{0: User, 1: JobPosting, 2: Application}
 */
function decisionSetup(string $status = 'scored'): array
{
    $user = User::factory()->create(['role' => 'hr', 'name' => 'Rina Recruiter']);
    $job = JobPosting::factory()->for($user->company, 'company')->create();
    $application = Application::factory()->create([
        'company_id' => $user->company_id,
        'job_id' => $job->id,
        'status' => $status,
    ]);

    return [$user, $job, $application];
}

test('a recruiter records a decision with notes and it is logged', function () {
    [$user, $job, $application] = decisionSetup('scored');

    $this->actingAs($user)
        ->patch(route('job-postings.candidates.decision', [$job, $application]), ['decision' => 'shortlisted', 'notes' => 'Strong portfolio.'])
        ->assertRedirect(route('job-postings.candidates.show', [$job, $application]))
        ->assertSessionHas('status', 'Decision saved: Shortlisted.');

    $application->refresh();
    expect($application->status)->toBe('shortlisted')
        ->and($application->reviewed_by)->toBe($user->id)
        ->and($application->reviewed_at)->not->toBeNull()
        ->and($application->notes)->toBe('Strong portfolio.');

    $log = ActivityLog::query()->sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->application_id)->toBe($application->id)
        ->and($log->action)->toBe('status_changed')
        ->and($log->meta)->toBe(['from' => 'scored', 'to' => 'shortlisted']);
});

test('a decision can be changed and re-submitting the same decision writes no log', function () {
    [$user, $job, $application] = decisionSetup('shortlisted');
    $url = route('job-postings.candidates.decision', [$job, $application]);

    $this->actingAs($user)->patch($url, ['decision' => 'rejected']);

    expect($application->refresh()->status)->toBe('rejected')
        ->and(ActivityLog::query()->sole()->meta)->toBe(['from' => 'shortlisted', 'to' => 'rejected']);

    $this->actingAs($user)->patch($url, ['decision' => 'rejected', 'notes' => 'Salary mismatch.'])
        ->assertSessionHas('status', 'Decision saved: Rejected.');

    expect($application->refresh()->notes)->toBe('Salary mismatch.')
        ->and(ActivityLog::query()->count())->toBe(1);
});

test('a user of another company cannot record a decision', function () {
    [, $job, $application] = decisionSetup('scored');
    $outsider = User::factory()->create(['role' => 'hr']);

    $this->actingAs($outsider)
        ->patch(route('job-postings.candidates.decision', [$job, $application]), ['decision' => 'hired'])
        ->assertForbidden();

    expect($application->refresh()->status)->toBe('scored')
        ->and($application->reviewed_by)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
});

test('only recruiter decisions are accepted', function (string $decision) {
    [$user, $job, $application] = decisionSetup('scored');

    $this->actingAs($user)
        ->patch(route('job-postings.candidates.decision', [$job, $application]), ['decision' => $decision])
        ->assertSessionHasErrors('decision');

    expect($application->refresh()->status)->toBe('scored');
})->with(['scored', 'analyzing', '']);

test('a candidate still being processed is not changed', function (string $status) {
    [$user, $job, $application] = decisionSetup($status);

    $this->actingAs($user)
        ->patch(route('job-postings.candidates.decision', [$job, $application]), ['decision' => 'hired', 'notes' => 'Too early.'])
        ->assertRedirect(route('job-postings.candidates.show', [$job, $application]))
        ->assertSessionHasErrors('decision');

    expect($application->refresh()->status)->toBe($status)
        ->and($application->notes)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
})->with(['analyzing', 'parsing']);

test('the candidate page shows the decision form and who decided', function () {
    [$user, $job, $application] = decisionSetup('scored');
    $url = route('job-postings.candidates.show', [$job, $application]);

    $this->actingAs($user)->get($url)
        ->assertOk()
        ->assertSee('Recruiter decision')
        ->assertSee(route('job-postings.candidates.decision', [$job, $application]), false)
        ->assertSee('name="decision"', false);

    $colleague = User::factory()->create(['role' => 'hr', 'company_id' => $user->company_id, 'name' => 'Dewi Colleague']);
    $application->recordDecision('interview', $colleague, 'Book a call.');

    $this->actingAs($user)->get($url)
        ->assertOk()
        ->assertSee('Decided by Dewi Colleague')
        ->assertSee('Book a call.');
});

test('bulk AI screening skips candidates with a recorded decision', function () {
    Queue::fake();
    [$user, $job, $rejected] = decisionSetup('rejected');
    AiProviderSetting::factory()->for($user->company)->create();
    $waiting = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'queued']);

    foreach ([$rejected, $waiting] as $application) {
        ApplicationDocument::factory()->for($application)->create(['parsing_status' => 'success', 'parsed_text' => 'Senior PHP developer.']);
    }

    $this->actingAs($user)->post(route('job-postings.screening.store', $job));

    Queue::assertPushed(ScreenApplication::class, 1);
    Queue::assertPushed(ScreenApplication::class, fn (ScreenApplication $queued) => $queued->application->is($waiting));
    expect($rejected->refresh()->status)->toBe('rejected');
});
