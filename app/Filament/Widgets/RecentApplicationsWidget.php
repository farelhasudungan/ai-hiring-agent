<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Applications\ApplicationResource;
use App\Models\AiScreening;
use App\Models\Application;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentApplicationsWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Lamaran terbaru';

    public static function canView(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->exists && $user->company_id !== null;
    }

    public function table(Table $table): Table
    {
        $companyId = Filament::auth()->user()?->company_id;

        return $table
            ->query(
                Application::query()
                    ->forCompany($companyId)
                    ->with(['candidate', 'job', 'latestAiScreening'])
                    ->latest('submitted_at')
                    ->limit(6)
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('candidate.full_name')->label('Kandidat'),
                TextColumn::make('job.title')->label('Lowongan'),
                TextColumn::make('status')->label('Status')
                    ->formatStateUsing(fn (string $state): string => Application::statusOptions()[$state] ?? $state),
                TextColumn::make('latest_match_score')->label('Skor AI')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state}%" : 'Belum dinilai')
                    ->placeholder('Belum dinilai'),
                TextColumn::make('latestAiScreening.recommendation')->label('Rekomendasi AI')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => AiScreening::recommendationOptions()[$state ?? ''] ?? '—')
                    ->placeholder('—'),
                TextColumn::make('submitted_at')->label('Tanggal melamar')->dateTime('d M Y H:i'),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (Application $record): string => ApplicationResource::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading('Belum ada lamaran masuk')
            ->emptyStateDescription('Bagikan link portal karier perusahaan Anda agar pelamar mulai mengirimkan CV.');
    }
}
