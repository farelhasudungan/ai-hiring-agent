<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Job;
use App\Support\CompanySubdomain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyPortalController extends Controller
{
    public function index(Request $request, Company $company): View
    {
        abort_if(CompanySubdomain::isReserved($company->slug), 404);

        $search = trim((string) $request->query('q', ''));
        $department = trim((string) $request->query('department', ''));
        $location = trim((string) $request->query('location', ''));

        $baseQuery = $company->jobs()->where('status', 'open');

        $departments = (clone $baseQuery)
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        $locations = (clone $baseQuery)
            ->whereNotNull('location')
            ->where('location', '!=', '')
            ->distinct()
            ->orderBy('location')
            ->pluck('location');

        $totalOpenJobs = (clone $baseQuery)->count();

        $jobs = (clone $baseQuery)
            ->withCount('questions')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $like = '%'.$escaped.'%';

                $query->where(function (Builder $nested) use ($like): void {
                    $nested->where('title', 'like', $like)
                        ->orWhere('department', 'like', $like)
                        ->orWhere('location', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when($department !== '', fn (Builder $query): Builder => $query->where('department', $department))
            ->when($location !== '', fn (Builder $query): Builder => $query->where('location', $location))
            ->latest('created_at')
            ->paginate(12)
            ->withQueryString();

        return view('portal.index', [
            'company' => $company,
            'jobs' => $jobs,
            'totalOpenJobs' => $totalOpenJobs,
            'departments' => $departments,
            'locations' => $locations,
            'filters' => [
                'q' => $search,
                'department' => $department,
                'location' => $location,
            ],
        ]);
    }

    public function show(Company $company, Job $job): View
    {
        abort_if(CompanySubdomain::isReserved($company->slug), 404);
        abort_unless($job->company_id === $company->id && $job->status === 'open', 404);

        $job->loadCount('questions');

        return view('portal.show', [
            'company' => $company,
            'job' => $job,
        ]);
    }
}
