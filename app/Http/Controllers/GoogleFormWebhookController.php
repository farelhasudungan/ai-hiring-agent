<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGoogleFormResponseRequest;
use App\Services\Intake\Adapters\GoogleFormIntakeAdapter;
use App\Services\Intake\IntakeService;
use Illuminate\Http\JsonResponse;

class GoogleFormWebhookController extends Controller
{
    public function __construct(public IntakeService $intakeService, public GoogleFormIntakeAdapter $adapter) {}

    public function store(StoreGoogleFormResponseRequest $request): JsonResponse
    {
        $jobPosting = $request->jobPosting();

        if ($jobPosting->status !== 'open') {
            return response()->json(['message' => "The job posting is {$jobPosting->status}, so it does not accept new candidates. Open it again or unlink this form."], 409);
        }

        $result = $this->intakeService->ingest($this->adapter, [$request->validated()], $jobPosting, null);

        return response()->json($result, $result['created'] > 0 ? 201 : 200);
    }
}
