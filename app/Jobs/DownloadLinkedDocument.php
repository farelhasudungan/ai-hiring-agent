<?php

namespace App\Jobs;

use App\Models\ApplicationDocument;
use App\Services\Intake\Adapters\PdfIntakeAdapter;
use App\Services\Intake\DriveLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Downloads a publicly shared Google Drive file that a sheet row links to,
 * then hands it to the regular PDF parsing job.
 */
class DownloadLinkedDocument implements ShouldQueue
{
    use Queueable;

    public const INACCESSIBLE_MESSAGE = "The linked file could not be read as a PDF. Make sure it is a PDF shared as 'Anyone with the link'.";

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function __construct(public ApplicationDocument $document) {}

    public function handle(): void
    {
        $link = DriveLink::parse((string) $this->document->source_url);

        if ($link === null) {
            $this->markFailed('The link is not a supported Google Drive file link.');

            return;
        }

        $response = Http::connectTimeout(5)
            ->timeout(30)
            ->withOptions(['stream' => true])
            ->get($link->downloadUrl());

        if ($response->status() === 429 || $response->serverError()) {
            $response->throw();
        }

        $content = $response->successful() ? $this->readBody($response) : '';

        if (! PdfIntakeAdapter::looksLikePdf($content)) {
            $this->markFailed(self::INACCESSIBLE_MESSAGE);

            return;
        }

        if (strlen($content) > PdfIntakeAdapter::MAX_PDF_BYTES) {
            $this->markFailed('The linked file is larger than the '.(PdfIntakeAdapter::MAX_PDF_BYTES / 1024 / 1024).' MB limit.');

            return;
        }

        $path = "applications/{$this->document->application->company_id}/".Str::uuid().'.pdf';
        Storage::disk(config('filesystems.intake_disk'))->put($path, $content);

        $this->document->update([
            'file_path' => $path,
            'origin_name' => $this->remoteFileName($response),
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'content_hash' => hash('sha256', $content),
            'error_message' => null,
        ]);

        ParseApplicationDocument::dispatch($this->document);
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed('The linked file could not be downloaded. Import the sheet again to retry.');
    }

    /**
     * Read at most one byte more than the size limit, so oversized files are not pulled into memory.
     */
    private function readBody(Response $response): string
    {
        $body = $response->toPsrResponse()->getBody();
        $limit = PdfIntakeAdapter::MAX_PDF_BYTES + 1;
        $content = '';

        while (! $body->eof() && strlen($content) < $limit) {
            $content .= $body->read(min(1024 * 1024, $limit - strlen($content)));
        }

        return $content;
    }

    private function remoteFileName(Response $response): ?string
    {
        $name = preg_match('/filename="([^"]+)"/', $response->header('Content-Disposition'), $matches) === 1
            ? basename($matches[1])
            : '';

        return $name === '' ? null : Str::limit($name, 250, '');
    }

    private function markFailed(string $message): void
    {
        $this->document->update(['parsing_status' => 'failed', 'error_message' => $message]);
        $this->document->application->refreshIntakeStatus();
    }
}
