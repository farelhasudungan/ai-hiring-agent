<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\ApplicationDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApplicationDocument>
 */
class ApplicationDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'type' => 'resume',
            'file_name' => 'resume.pdf',
            'file_path' => 'applications/resume.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => fake()->numberBetween(50_000, 5_000_000),
            'parsing_status' => 'pending',
            'parsed_text' => null,
            'error_message' => null,
        ];
    }

    /**
     * A sheet row whose text is available without parsing.
     */
    public function sheetRow(string $text = "Name: Jane Doe\nEmail: jane@example.com"): static
    {
        return $this->state([
            'type' => 'sheet_row',
            'file_name' => 'candidates.csv row 2',
            'file_path' => 'applications/row.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => strlen($text),
            'parsing_status' => 'success',
            'parsed_text' => $text,
        ]);
    }

    /**
     * A document that still has to be downloaded from Google Drive.
     */
    public function linked(string $fileId = '1AbCdEfGhIjKlMnOpQrStUv'): static
    {
        return $this->state([
            'file_name' => 'CV',
            'file_path' => null,
            'source_url' => "https://drive.google.com/file/d/{$fileId}/view",
            'mime_type' => null,
            'size_bytes' => null,
        ]);
    }
}
