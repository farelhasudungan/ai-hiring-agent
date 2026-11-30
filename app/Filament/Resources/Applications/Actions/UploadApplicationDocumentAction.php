<?php

namespace App\Filament\Resources\Applications\Actions;

use App\Models\Application;
use App\Models\ApplicationDocument;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

class UploadApplicationDocumentAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'uploadDocument';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Unggah dokumen')
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->color('gray')
            ->authorize('update')
            ->modalHeading('Unggah dokumen pendukung')
            ->modalDescription('Tambahkan dokumen seperti Transkrip Nilai, Ijazah, Sertifikat, atau Portofolio ke lamaran ini.')
            ->modalSubmitActionLabel('Simpan dokumen')
            ->schema([
                Select::make('type')
                    ->label('Jenis dokumen')
                    ->options(ApplicationDocument::supportingTypeOptions())
                    ->required()
                    ->rules(['required', 'string', Rule::in(array_keys(ApplicationDocument::supportingTypeOptions()))]),
                TextInput::make('label')
                    ->label('Nama / Keterangan dokumen (opsional)')
                    ->placeholder('Contoh: Transkrip Nilai S1 atau Ijazah Sarjana')
                    ->maxLength(120),
                FileUpload::make('file')
                    ->label('Berkas dokumen')
                    ->storeFiles(false)
                    ->required()
                    ->maxSize(5120)
                    ->acceptedFileTypes([
                        'application/pdf',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'image/png',
                        'image/jpeg',
                    ])
                    ->helperText('PDF, DOCX, PNG, atau JPG, maksimal 5 MB. Berkas disimpan secara privat.'),
            ])
            ->successNotificationTitle('Dokumen berhasil diunggah')
            ->action(function (Application $record, array $data): void {
                $uploaded = $data['file'] ?? null;

                if (! $uploaded instanceof UploadedFile) {
                    throw new RuntimeException('Berkas dokumen tidak valid.');
                }

                $disk = Storage::disk();
                $directory = "applications/{$record->company_id}/{$record->id}";
                $storedName = $uploaded->hashName();
                $filePath = $directory.'/'.$storedName;
                $stored = false;

                $originalName = basename($uploaded->getClientOriginalName());
                $extension = pathinfo($originalName, PATHINFO_EXTENSION);
                $customLabel = is_string($data['label'] ?? null) ? trim($data['label']) : '';

                $displayName = $customLabel !== ''
                    ? ($extension !== '' ? Str::limit($customLabel, 240, '').'.'.$extension : Str::limit($customLabel, 255, ''))
                    : Str::limit($originalName, 255, '');

                try {
                    if ($disk->putFileAs($directory, $uploaded, $storedName, ['visibility' => 'private']) === false) {
                        throw new RuntimeException('Dokumen tidak dapat disimpan.');
                    }

                    $stored = true;

                    DB::transaction(function () use ($record, $data, $displayName, $filePath, $uploaded): void {
                        $document = $record->documents()->create([
                            'type' => $data['type'],
                            'file_name' => $displayName,
                            'file_path' => $filePath,
                            'mime_type' => $uploaded->getMimeType(),
                            'size_bytes' => $uploaded->getSize(),
                            'parsing_status' => 'pending',
                        ]);

                        $typeLabel = ApplicationDocument::typeOptions()[$data['type']] ?? $data['type'];

                        $record->activityLogs()->create([
                            'user_id' => Filament::auth()->id(),
                            'candidate_id' => $record->candidate_id,
                            'action' => 'updated',
                            'description' => "Dokumen {$typeLabel} ({$document->file_name}) ditambahkan oleh tim.",
                            'meta' => [
                                'document_id' => $document->id,
                                'document_type' => $data['type'],
                            ],
                        ]);
                    });
                } catch (Throwable $exception) {
                    if ($stored) {
                        try {
                            $disk->delete($filePath);
                        } catch (Throwable $cleanupException) {
                            report($cleanupException);
                        }
                    }

                    if ($exception instanceof FilesystemException) {
                        report($exception);
                        abort(503, 'Penyimpanan dokumen sedang tidak tersedia. Silakan coba lagi.');
                    }

                    throw $exception;
                }

                $this->success();
            });
    }
}
