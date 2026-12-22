<?php

namespace App\Services\Intake;

use App\Jobs\DownloadLinkedDocument;
use App\Jobs\ParseApplicationDocument;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\Intake\Contracts\IntakeAdapter;
use App\Services\Intake\Data\NormalizedCandidate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class IntakeService
{
    /**
     * Run the adapter and create one application per new candidate.
     *
     * A candidate that already exists for the job is skipped, but its linked
     * documents that failed to download are tried again. Without a user, the
     * input arrived on its own, e.g. from a connected Google Form.
     *
     * @param  array<int, mixed>  $inputs
     * @return array{created: int, duplicates: int, retried: int, rejected: list<string>}
     */
    public function ingest(IntakeAdapter $adapter, array $inputs, JobPosting $job, ?User $user): array
    {
        $batch = $adapter->collect($inputs, $job->company_id);

        $created = 0;
        $duplicates = 0;
        $retried = 0;
        $seenHashes = [];

        foreach ($batch->candidates as $candidate) {
            $existing = in_array($candidate->dedupHash, $seenHashes, true) ? null : $this->findExisting($job, $candidate->dedupHash);

            if ($existing !== null || in_array($candidate->dedupHash, $seenHashes, true)) {
                $this->deleteStoredFiles($candidate);
                $retried += $existing === null ? 0 : $this->retryFailedDownloads($existing);
                $duplicates++;

                continue;
            }

            $seenHashes[] = $candidate->dedupHash;

            $documents = DB::transaction(fn (): array => $this->createApplication($candidate, $job, $user));

            foreach ($documents as $document) {
                if ($document->parsing_status !== 'pending') {
                    continue;
                }

                $document->file_path === null
                    ? DownloadLinkedDocument::dispatch($document)
                    : ParseApplicationDocument::dispatch($document);
            }

            $created++;
        }

        return ['created' => $created, 'duplicates' => $duplicates, 'retried' => $retried, 'rejected' => $batch->rejected];
    }

    /**
     * @return list<ApplicationDocument>
     */
    private function createApplication(NormalizedCandidate $candidate, JobPosting $job, ?User $user): array
    {
        $hasPendingDocuments = collect($candidate->documents)->contains(fn ($document): bool => $document->parsedText === null);

        $application = Application::create([
            'company_id' => $job->company_id,
            'job_id' => $job->id,
            'full_name' => $candidate->fullName,
            'email' => $candidate->email,
            'source' => $candidate->source,
            'status' => $hasPendingDocuments ? 'parsing' : 'queued',
            'submitted_at' => now(),
        ]);

        ActivityLog::create([
            'user_id' => $user?->id,
            'application_id' => $application->id,
            'action' => 'created',
            'description' => "Application imported from {$candidate->label}",
            'meta' => ['origin' => $candidate->documents[0]->originName ?? null],
        ]);

        $documents = [];

        foreach ($candidate->documents as $document) {
            $documents[] = $application->documents()->create([
                'type' => $document->type,
                'file_name' => $document->fileName,
                'origin_name' => $document->originName,
                'file_path' => $document->storedPath,
                'source_url' => $document->sourceUrl,
                'mime_type' => $document->mimeType,
                'size_bytes' => $document->sizeBytes,
                'content_hash' => $document->contentHash,
                'parsing_status' => $document->parsedText === null ? 'pending' : 'success',
                'parsed_text' => $document->parsedText,
            ]);
        }

        return $documents;
    }

    private function findExisting(JobPosting $job, string $hash): ?Application
    {
        return Application::query()
            ->where('job_id', $job->id)
            ->whereHas('documents', fn ($query) => $query->where('content_hash', $hash))
            ->first();
    }

    private function deleteStoredFiles(NormalizedCandidate $candidate): void
    {
        $paths = array_filter(array_map(fn ($document): ?string => $document->storedPath, $candidate->documents));

        if ($paths !== []) {
            Storage::disk(config('filesystems.intake_disk'))->delete(array_values($paths));
        }
    }

    /**
     * Queue another download for linked documents that could not be fetched before,
     * for example after the owner fixed the sharing settings.
     */
    private function retryFailedDownloads(Application $application): int
    {
        $documents = $application->documents()
            ->where('parsing_status', 'failed')
            ->whereNotNull('source_url')
            ->whereNull('file_path')
            ->get();

        if ($documents->isEmpty()) {
            return 0;
        }

        foreach ($documents as $document) {
            $document->update(['parsing_status' => 'pending', 'error_message' => null]);
        }

        $application->refreshIntakeStatus();
        $documents->each(fn (ApplicationDocument $document) => DownloadLinkedDocument::dispatch($document));

        return $documents->count();
    }
}
