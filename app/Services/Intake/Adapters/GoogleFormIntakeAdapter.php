<?php

namespace App\Services\Intake\Adapters;

use App\Services\Intake\Contracts\IntakeAdapter;
use App\Services\Intake\Data\IntakeBatch;
use App\Services\Intake\Data\NormalizedCandidateDocument;
use App\Services\Intake\FieldCandidateBuilder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reads Google Form responses sent by the Apps Script of a connected form.
 *
 * Every response is one candidate, built from its answers. Uploaded files
 * arrive base64 encoded and are kept when they are PDFs. The response id
 * identifies the candidate, so a response that is sent again, or edited
 * later, is never imported twice.
 */
class GoogleFormIntakeAdapter implements IntakeAdapter
{
    public function __construct(public FieldCandidateBuilder $candidateBuilder) {}

    /**
     * @param  array<int, array{response_id: string, respondent_email?: string|null, answers: list<array{question?: string|null, answer?: string|null}>, files?: list<array{question?: string|null, name: string, mime_type: string, content: string}>|null}>  $inputs  Validated responses.
     */
    public function collect(array $inputs, int $companyId): IntakeBatch
    {
        $candidates = [];
        $rejected = [];

        foreach ($inputs as $response) {
            $label = 'Google Form response '.Str::substr($response['response_id'], -8);
            $fields = [];

            foreach ($response['answers'] as $index => $answer) {
                $value = trim((string) ($answer['answer'] ?? ''));

                if ($value !== '') {
                    $fields[] = [$answer['question'] ?? 'Question '.($index + 1), $value];
                }
            }

            $candidates[] = $this->candidateBuilder->build(
                fields: $fields,
                label: $label,
                source: 'google_form',
                companyId: $companyId,
                rejected: $rejected,
                dedupHash: hash('sha256', 'google-form:'.$response['response_id']),
                email: $response['respondent_email'] ?? null,
                files: $this->files($response['files'] ?? [], $label, $companyId, $rejected),
            );
        }

        return new IntakeBatch($candidates, $rejected);
    }

    /**
     * @param  list<array{question?: string|null, name: string, mime_type: string, content: string}>  $files
     * @param  list<string>  $rejected
     * @return list<NormalizedCandidateDocument>
     */
    private function files(array $files, string $label, int $companyId, array &$rejected): array
    {
        $documents = [];

        foreach ($files as $file) {
            $content = base64_decode($file['content'], true);

            if ($content === false || ! PdfIntakeAdapter::looksLikePdf($content) || strlen($content) > PdfIntakeAdapter::MAX_PDF_BYTES) {
                $rejected[] = "{$label}, {$file['name']}: not a valid PDF or too large";

                continue;
            }

            $path = "applications/{$companyId}/".Str::uuid().'.pdf';
            Storage::disk(config('filesystems.intake_disk'))->put($path, $content);

            $documents[] = new NormalizedCandidateDocument(
                fileName: $file['name'],
                originName: null,
                storedPath: $path,
                mimeType: 'application/pdf',
                sizeBytes: strlen($content),
                contentHash: hash('sha256', $content),
                type: $this->candidateBuilder->documentType($file['question'] ?? '', 'resume'),
            );
        }

        return $documents;
    }
}
