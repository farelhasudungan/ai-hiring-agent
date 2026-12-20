<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJobPostingRequest;
use App\Http\Requests\UpdateJobPostingRequest;
use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class JobPostingController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', JobPosting::class);

        $jobPostings = JobPosting::query()
            ->where('company_id', $request->user()->company_id)
            ->withCount('applications')
            ->when(
                in_array($request->query('status'), JobPosting::STATUSES, true),
                fn ($query) => $query->where('status', $request->query('status')),
            )
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('job-postings.index', ['jobPostings' => $jobPostings]);
    }

    public function create(): View
    {
        Gate::authorize('create', JobPosting::class);

        return view('job-postings.create');
    }

    public function store(StoreJobPostingRequest $request): RedirectResponse
    {
        $jobPosting = JobPosting::query()->create([
            ...$request->validated(),
            'company_id' => $request->user()->company_id,
        ]);

        return redirect()->route('job-postings.show', $jobPosting)->with('status', 'Job posting created.');
    }

    public function show(JobPosting $jobPosting): View
    {
        Gate::authorize('view', $jobPosting);

        $applications = $jobPosting->applications()
            ->with([
                'documents',
                'aiScreenings' => fn ($query) => $query->latest('id'),
            ])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('job-postings.show', [
            'jobPosting' => $jobPosting->loadCount('applications'),
            'screenableCount' => $jobPosting->screenableApplications()->count(),
            'applications' => $applications,
            'hasCandidatesInProgress' => $applications->contains(fn (Application $application): bool => in_array($application->status, Application::IN_PROGRESS_STATUSES, true)),
        ]);
    }

    public function edit(JobPosting $jobPosting): View
    {
        Gate::authorize('update', $jobPosting);

        return view('job-postings.edit', ['jobPosting' => $jobPosting]);
    }

    public function update(UpdateJobPostingRequest $request, JobPosting $jobPosting): RedirectResponse
    {
        $jobPosting->update($request->validated());

        return redirect()->route('job-postings.show', $jobPosting)->with('status', 'Job posting updated.');
    }

    public function destroy(JobPosting $jobPosting): RedirectResponse
    {
        Gate::authorize('delete', $jobPosting);

        $applicationIds = $jobPosting->applications()->select('id');

        $documentPaths = ApplicationDocument::query()
            ->whereIn('application_id', $applicationIds)
            ->whereNotNull('file_path')
            ->pluck('file_path')
            ->all();

        $summaryPaths = AiScreening::query()
            ->where(fn ($query) => $query->where('job_id', $jobPosting->id)->orWhereIn('application_id', $applicationIds))
            ->whereNotNull('summary_path')
            ->pluck('summary_path')
            ->all();

        $jobPosting->delete();

        Storage::disk(config('filesystems.intake_disk'))->delete($documentPaths);
        Storage::disk('local')->delete($summaryPaths);

        return redirect()->route('job-postings.index')->with('status', 'Job posting deleted.');
    }
}
