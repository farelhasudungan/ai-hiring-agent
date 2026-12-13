<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSheetIntakeRequest;
use App\Models\JobPosting;
use App\Services\Intake\Adapters\SheetIntakeAdapter;
use App\Services\Intake\IntakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class SheetIntakeController extends Controller
{
    public function __construct(public IntakeService $intakeService, public SheetIntakeAdapter $adapter) {}

    public function store(StoreSheetIntakeRequest $request, JobPosting $jobPosting): JsonResponse|RedirectResponse
    {
        $result = $this->intakeService->ingest($this->adapter, [$request->file('sheet')], $jobPosting, $request->user());

        if ($request->wantsJson()) {
            return response()->json($result, 201);
        }

        $status = "{$result['created']} candidate(s) imported, {$result['duplicates']} duplicate(s) skipped.";

        if ($result['retried'] > 0) {
            $status .= " {$result['retried']} failed file download(s) queued again.";
        }

        return redirect()
            ->route('job-postings.show', $jobPosting)
            ->with('status', $status)
            ->with('intake_rejected', $result['rejected'])
            ->with('intake_source', 'sheet');
    }
}
