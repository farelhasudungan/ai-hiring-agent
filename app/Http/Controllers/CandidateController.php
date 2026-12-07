<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCandidateDecisionRequest;
use App\Models\Application;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CandidateController extends Controller
{
    public function show(JobPosting $jobPosting, Application $application): View
    {
        Gate::authorize('view', $jobPosting);

        $application->load(['documents', 'reviewer', 'aiScreenings' => fn ($query) => $query->latest('id')]);

        $screening = $application->aiScreenings->firstWhere('status', 'success')
            ?? $application->aiScreenings->first();

        return view('job-postings.candidates.show', [
            'jobPosting' => $jobPosting,
            'application' => $application,
            'screening' => $screening,
        ]);
    }

    /**
     * Records the recruiter's hiring decision. The AI only recommends.
     */
    public function updateDecision(UpdateCandidateDecisionRequest $request, JobPosting $jobPosting, Application $application): RedirectResponse
    {
        $decision = $request->validated('decision');
        $redirect = redirect()->route('job-postings.candidates.show', [$jobPosting, $application]);

        if (! $application->recordDecision($decision, $request->user(), $request->validated('notes'))) {
            return $redirect->withErrors(['decision' => 'This candidate is still being processed. Try again once parsing or AI screening finishes.']);
        }

        return $redirect->with('status', 'Decision saved: '.Application::DECISIONS[$decision].'.');
    }
}
