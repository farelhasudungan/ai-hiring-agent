<?php

namespace App\Jobs;

use App\Models\Application;
use App\Services\Hiring\ApplicationScreeningService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeApplicationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public int $applicationId,
        public ?int $triggeredByUserId = null,
    ) {
    }

    public function handle(ApplicationScreeningService $screeningService): void
    {
        $application = Application::query()->find($this->applicationId);

        if (! $application) {
            return;
        }

        $screeningService->analyze($application, $this->triggeredByUserId);
    }
}
