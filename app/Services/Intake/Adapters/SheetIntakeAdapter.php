<?php

namespace App\Services\Intake\Adapters;

use App\Services\Intake\Contracts\IntakeAdapter;
use App\Services\Intake\Data\IntakeBatch;
use App\Services\Intake\Data\NormalizedCandidate;
use App\Services\Intake\Data\NormalizedCandidateDocument;
use App\Services\Intake\DriveLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reads CSV sheets where every row is one candidate.
 *
 * Sheets do not share a schema, so a row is kept as "Header: value" lines
 * for the AI to read. Only Google Drive links are treated specially: each
 * one becomes a separate document that is downloaded later.
 */
class SheetIntakeAdapter implements IntakeAdapter
{
    public const MAX_ROWS = 500;

    private const DOCUMENT_TYPE_PATTERNS = [
        'resume' => '/\b(cv|resume|résumé|curriculum)\b/iu',
        'cover_letter' => '/(motivation|motivasi|cover|surat lamaran)/iu',
        'portfolio' => '/(portfolio|portofolio)/iu',
    ];

    /**
     * @param  array<int, UploadedFile>  $inputs
     */
    public function collect(array $inputs, int $companyId): IntakeBatch
    {
        $candidates = [];
        $rejected = [];

        foreach ($inputs as $file) {
            $sheetName = $file->getClientOriginalName();
            $rows = $this->readRows((string) file_get_contents($file->getRealPath()));
            $headers = $this->headers(array_shift($rows) ?? []);

            if ($headers === []) {
                $rejected[] = "{$sheetName}: the sheet is empty or has no header row";

                continue;
            }

            $imported = 0;

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;
                $fields = $this->fields($headers, $row);

                if ($fields === []) {
                    continue;
                }

                if ($imported === self::MAX_ROWS) {
                    $rejected[] = "{$sheetName}: only the first ".self::MAX_ROWS.' candidates were imported';

                    break;
                }

                $candidates[] = $this->candidate($fields, "{$sheetName} row {$rowNumber}", $companyId, $rejected);
                $imported++;
            }
        }

        return new IntakeBatch($candidates, $rejected);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $fields  Header and value of every filled cell.
     * @param  list<string>  $rejected
     */
    private function candidate(array $fields, string $label, int $companyId, array &$rejected): NormalizedCandidate
    {
        $text = implode("\n", array_map(fn (array $field): string => "{$field[0]}: {$field[1]}", $fields));
        $hash = hash('sha256', mb_strtolower((string) preg_replace('/\s+/u', ' ', $text)));
        $path = "applications/{$companyId}/".Str::uuid().'.txt';
        Storage::disk(config('filesystems.intake_disk'))->put($path, $text);

        $documents = [new NormalizedCandidateDocument(
            fileName: $label,
            originName: null,
            storedPath: $path,
            mimeType: 'text/plain',
            sizeBytes: strlen($text),
            contentHash: $hash,
            type: 'sheet_row',
            parsedText: $text,
        )];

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
            source: 'sheet',
            label: $label,
            dedupHash: $hash,
            documents: $documents,
            fullName: $this->fullName($fields),
            email: $this->email($fields),
        );
    }

    /**
     * @return list<list<string|null>>
     */
    private function readRows(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $delimiter = $this->delimiter((string) strtok($content, "\r\n"));
        $rows = [];

        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }

    private function delimiter(string $headerLine): string
    {
        $counts = array_map(fn (string $delimiter): int => substr_count($headerLine, $delimiter), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @param  list<string|null>  $row
     * @return list<string>
     */
    private function headers(array $row): array
    {
        $headers = array_map(fn (?string $header): string => trim((string) $header), $row);

        if (array_filter($headers) === []) {
            return [];
        }

        return array_map(
            fn (string $header, int $index): string => $header === '' ? 'Column '.($index + 1) : $header,
            $headers,
            array_keys($headers),
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string|null>  $row
     * @return list<array{0: string, 1: string}>
     */
    private function fields(array $headers, array $row): array
    {
        $fields = [];

        foreach ($row as $index => $value) {
            $value = trim((string) $value);

            if ($value !== '') {
                $fields[] = [$headers[$index] ?? 'Column '.($index + 1), $value];
            }
        }

        return $fields;
    }

    private function documentType(string $header): string
    {
        foreach (self::DOCUMENT_TYPE_PATTERNS as $type => $pattern) {
            if (preg_match($pattern, $header) === 1) {
                return $type;
            }
        }

        return 'other';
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
