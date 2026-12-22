<?php

namespace App\Http\Controllers;

use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class GoogleFormConnectionController extends Controller
{
    /**
     * Generate a token for the posting's Google Form, replacing any earlier one.
     */
    public function store(JobPosting $jobPosting): RedirectResponse
    {
        Gate::authorize('update', $jobPosting);

        $hadToken = $jobPosting->hasGoogleForm();
        $token = $jobPosting->connectGoogleForm();

        return redirect()
            ->route('job-postings.show', $jobPosting)
            ->with('status', $hadToken ? 'New Google Form token generated. Paste the updated script into your form.' : 'Google Form token generated. Paste the script into your form.')
            ->with('google_form_token', $token)
            ->with('intake_source', 'google_form');
    }

    public function destroy(JobPosting $jobPosting): RedirectResponse
    {
        Gate::authorize('update', $jobPosting);

        $jobPosting->disconnectGoogleForm();

        return redirect()
            ->route('job-postings.show', $jobPosting)
            ->with('status', 'Google Form disconnected. New responses are no longer imported.')
            ->with('intake_source', 'google_form');
    }
}
