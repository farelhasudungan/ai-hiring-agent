<?php

namespace App\Filament\Resources\Jobs\Pages;

use App\Filament\Resources\Jobs\JobResource;
use App\Models\Application;
use App\Models\Job;
use App\Services\Hiring\ApplicationScreeningService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewJob extends ViewRecord
{
    protected static string $resource = JobResource::class;

    public function getTitle(): string
    {
        return (string) $this->getRecordTitle();
    }

    public function getBreadcrumbs(): array
    {
        return [
            ...$this->getResourceBreadcrumbs(),
            $this->getRecordTitle(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('analyzeApplications')
                ->label('Analisis semua pelamar')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('primary')
                ->authorize('update')
                ->visible(fn (Job $record): bool => $record->applications()->exists())
                ->modalHeading('Analisis pelamar dengan kriteria lowongan?')
                ->modalDescription('AI akan mengekstrak CV dan membandingkan setiap pelamar pada lowongan ini menggunakan kriteria dan bobot penilaian yang sama.')
                ->modalSubmitActionLabel('Mulai analisis')
                ->schema([
                    Toggle::make('reanalyze_scored')
                        ->label('Analisis ulang pelamar yang sudah memiliki skor')
                        ->helperText('Aktifkan jika Anda baru saja mengubah kriteria atau bobot penilaian lowongan.')
                        ->default(false),
                ])
                ->action(function (Job $record, array $data, ApplicationScreeningService $screeningService): void {
                    $reanalyze = (bool) ($data['reanalyze_scored'] ?? false);
                    $user = Filament::auth()->user();

                    $applications = Application::query()
                        ->forCompany($user?->company_id)
                        ->where('job_id', $record->id)
                        ->where('status', '!=', 'archived')
                        ->when(! $reanalyze, fn ($query) => $query->whereNull('latest_match_score'))
                        ->get();

                    if ($applications->isEmpty()) {
                        Notification::make()
                            ->warning()
                            ->title('Tidak ada pelamar yang perlu dianalisis')
                            ->body('Semua pelamar aktif sudah memiliki skor. Aktifkan opsi analisis ulang jika ingin menilai kembali.')
                            ->send();

                        return;
                    }

                    $succeeded = 0;
                    $failed = 0;

                    foreach ($applications as $application) {
                        $screening = $screeningService->analyze($application, $user?->id);

                        if ($screening->status === 'success') {
                            $succeeded++;
                        } else {
                            $failed++;
                        }
                    }

                    if ($failed === 0) {
                        Notification::make()
                            ->success()
                            ->title("Analisis AI selesai untuk {$succeeded} pelamar")
                            ->body('Urutkan tabel lamaran berdasarkan Skor AI untuk membandingkan kandidat.')
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->warning()
                        ->title("Analisis selesai: {$succeeded} berhasil, {$failed} gagal")
                        ->body('Periksa detail lamaran yang gagal untuk melihat pesan error.')
                        ->send();
                }),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}
