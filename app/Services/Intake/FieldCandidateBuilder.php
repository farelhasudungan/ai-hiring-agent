<?php

namespace App\Services\Intake;

use App\Services\Intake\Data\NormalizedCandidate;
use App\Services\Intake\Data\NormalizedCandidateDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Turns labelled values, such as the cells of a sheet row or the answers of a
 * form response, into one candidate.
 *
 * The values do not share a schema, so they are kept as "Label: value" lines
 * for the AI to read. Only Google Drive links are treated specially: each one
 * becomes a separate document that is downloaded later.
 */
class FieldCandidateBuilder
{
    private const DOCUMENT_TYPE_PATTERNS = [
        'resume' => '/\b(cv|resume|résumé|curriculum)\b/iu',
        'cover_letter' => '/(motivation|motivasi|cover|surat lamaran)/iu',
        'portfolio' => '/(portfolio|portofolio)/iu',
    ];

    /**
     * Type of the document that holds the values as text, per candidate source.
     */
    private const TEXT_DOCUMENT_TYPES = [
        'sheet' => 'sheet_row',
        'google_form' => 'form_response',
    ];

    /**
     * @param  list<array{0: string, 1: string}>  $fields  Label and value of every filled field.
     * @param  list<string>  $rejected
     * @param  string|null  $dedupHash  Identifies the candidate when its values may change, e.g. a form response id. Defaults to a hash of the values.
     * @param  string|null  $email  Preferred over an email address found in the fields.
     * @param  list<NormalizedCandidateDocument>  $files  Documents already stored for the candidate.
     */
    public function build(
        array $fields,
        string $label,
        string $source,
        int $companyId,
        array &$rejected,
        ?string $dedupHash = null,
        ?string $email = null,
        array $files = [],
    ): NormalizedCandidate {
        $text = implode("\n", array_map(fn (array $field): string => "{$field[0]}: {$field[1]}", $fields));
        $hash = $dedupHash ?? hash('sha256', mb_strtolower((string) preg_replace('/\s+/u', ' ', $text)));
        $path = "applications/{$companyId}/".Str::uuid().'.txt';
        Storage::disk(config('filesystems.intake_disk'))->put($path, $text);

        $documents = [new NormalizedCandidateDocument(
            fileName: $label,
            originName: null,
            storedPath: $path,
            mimeType: 'text/plain',
            sizeBytes: strlen($text),
            contentHash: $hash,
            type: self::TEXT_DOCUMENT_TYPES[$source],
            parsedText: $text,
        ), ...$files];

        $seenFileIds = [];

        foreach ($fields as [$header, $value]) {
            foreach (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                if (! DriveLink::isDriveUrl($token)) {
                    continue;
                }

                $link = DriveLink::parse($token);

                if ($link === null) {
                    $rejected[] = DriveLink::isFolderUrl($token)
                        ? "{$label}, {$header}: Google Drive folder links are not supported, link each file separately"
                        : "{$label}, {$header}: unsupported Google Drive link, use the link of a single file";

                    continue;
                }

                if (in_array($link->fileId, $seenFileIds, true)) {
                    continue;
                }

                $seenFileIds[] = $link->fileId;
                $documents[] = new NormalizedCandidateDocument(
                    fileName: Str::limit($header, 250, ''),
                    originName: null,
                    storedPath: null,
                    mimeType: null,
                    sizeBytes: null,
                    contentHash: null,
                    type: $this->documentType($header),
                    sourceUrl: $link->canonicalUrl(),
                );
            }
        }

        return new NormalizedCandidate(
            source: $source,
            label: $label,
            dedupHash: $hash,
            documents: $documents,
            fullName: $this->fullName($fields),
            email: $email ?? $this->email($fields),
        );
    }

    /**
     * The document type a field label describes, e.g. "Upload your CV" is a resume.
     */
    public function documentType(string $label, string $fallback = 'other'): string
    {
        foreach (self::DOCUMENT_TYPE_PATTERNS as $type => $pattern) {
            if (preg_match($pattern, $label) === 1) {
                return $type;
            }
        }

        return $fallback;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $fields
     */
    private function fullName(array $fields): ?string
    {
        foreach ($fields as [$header, $value]) {
            if (preg_match('/\b(nama|name)\b/i', $header) === 1
                && preg_match('/(file|company|perusahaan|user|school|sekolah|universit|kampus)/i', $header) !== 1) {
                return Str::limit($value, 250, '');
            }
        }

        return null;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $fields
     */
    private function email(array $fields): ?string
    {
        foreach ($fields as [, $value]) {
            if (strlen($value) <= 250 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false) {
                return $value;
            }
        }

        return null;
    }
}
