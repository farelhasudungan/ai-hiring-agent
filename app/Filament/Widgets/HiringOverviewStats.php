<?php

namespace App\Filament\Widgets;

use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class HiringOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || ! $user->exists || $user->company_id === null) {
            return [
                Stat::make('Lowongan aktif', 0)->description('0 total lowongan'),
                Stat::make('Total lamaran', 0)->description('0 masuk 7 hari terakhir'),
                Stat::make('Sudah dinilai AI', 0)->description('Belum ada penilaian AI'),
                Stat::make('Shortlist & wawancara', 0)->description('0 diterima bekerja'),
            ];
        }

        $companyId = $user->company_id;

        $totalJobs = Job::query()->where('company_id', $companyId)->count();
        $openJobs = Job::query()->where('company_id', $companyId)->where('status', 'open')->count();
        $draftJobs = Job::query()->where('company_id', $companyId)->where('status', 'draft')->count();

        $appBase = Application::query()->forCompany($companyId);
        $totalApplications = (clone $appBase)->count();
        $recentApplications = (clone $appBase)->where('submitted_at', '>=', now()->subDays(7))->count();

        $scoredApplications = (clone $appBase)->whereNotNull('latest_match_score')->count();
        $avgScore = $scoredApplications > 0
            ? (int) round((float) (clone $appBase)->whereNotNull('latest_match_score')->avg('latest_match_score'))
            : null;

        $activePipeline = (clone $appBase)->whereIn('status', ['shortlisted', 'interview', 'hired'])->count();
        $hiredCount = (clone $appBase)->where('status', 'hired')->count();

        return [
            Stat::make('Lowongan aktif', $openJobs)
                ->description("{$totalJobs} total lowongan · {$draftJobs} draft")
                ->descriptionIcon(Heroicon::OutlinedBriefcase),

            Stat::make('Total lamaran', $totalApplications)
                ->description("{$recentApplications} masuk 7 hari terakhir")
                ->descriptionIcon(Heroicon::OutlinedInboxStack),

            Stat::make('Sudah dinilai AI', $scoredApplications)
                ->description($avgScore !== null ? "Rata-rata skor {$avgScore}/100" : 'Belum ada skor AI')
                ->descriptionIcon(Heroicon::OutlinedSparkles),

            Stat::make('Shortlist & wawancara', $activePipeline)
                ->description("{$hiredCount} diterima bekerja")
                ->descriptionIcon(Heroicon::OutlinedUsers),
        ];
    }
}
