<?php

namespace App\Services\Intake\Adapters;

use App\Services\Intake\Contracts\IntakeAdapter;
use App\Services\Intake\Data\IntakeBatch;
use App\Services\Intake\FieldCandidateBuilder;
use Illuminate\Http\UploadedFile;

/**
 * Reads CSV sheets where every row is one candidate, built from the header
 * and value of every filled cell.
 */
class SheetIntakeAdapter implements IntakeAdapter
{
    public const MAX_ROWS = 500;

    public function __construct(public FieldCandidateBuilder $candidateBuilder) {}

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

                $candidates[] = $this->candidateBuilder->build($fields, "{$sheetName} row {$rowNumber}", 'sheet', $companyId, $rejected);
                $imported++;
            }
        }

        return new IntakeBatch($candidates, $rejected);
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
}
