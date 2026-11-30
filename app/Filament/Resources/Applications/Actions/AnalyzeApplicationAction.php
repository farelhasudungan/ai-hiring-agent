<?php

namespace App\Filament\Resources\Applications\Actions;

use App\Models\Application;
use App\Services\Hiring\ApplicationScreeningService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class AnalyzeApplicationAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'analyzeAi';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(fn (Application $record): string => $record->latest_match_score !== null ? 'Analisis ulang AI' : 'Analisis AI')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('primary')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading('Jalankan analisis AI?')
            ->modalDescription('AI akan mengekstrak pengalaman, keahlian, dan pendidikan dari CV serta menilai kandidat berdasarkan kriteria dan bobot lowongan ini. Keputusan akhir tetap berada di tangan tim HR.')
            ->modalSubmitActionLabel('Mulai analisis')
            ->action(function (Application $record, ApplicationScreeningService $screeningService): void {
                $screening = $screeningService->analyze($record, Filament::auth()->id());

                if ($screening->status === 'success') {
                    Notification::make()
                        ->success()
                        ->title("Analisis AI selesai: {$screening->match_score}/100 ({$screening->recommendationLabel()})")
                        ->body('Hasil ekstraksi CV dan rincian skor per kriteria telah diperbarui.')
                        ->send();

                    return;
                }

                Notification::make()
                    ->danger()
                    ->title('Analisis AI gagal diproses')
                    ->body($screening->error_message ?? 'Periksa koneksi penyedia LLM lalu coba kembali.')
                    ->send();
            });
    }
}
