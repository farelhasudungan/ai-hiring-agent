<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CompanyAiAssistant;
use App\Filament\Pages\CompanyPortalSettings;
use App\Filament\Resources\Applications\ApplicationResource;
use App\Filament\Resources\Jobs\JobResource;
use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

class CompanyQuickActionsWidget extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.company-quick-actions';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = Filament::auth()->user();
        $company = ($user instanceof User && $user->exists && $user->company_id !== null)
            ? Company::query()->find($user->company_id)
            : null;

        return [
            'companyName' => $company?->name ?? 'Ruang Kerja Roku',
            'portalHost' => $company?->subdomainHost(),
            'portalUrl' => $company?->portalUrl(),
            'canCreateJob' => JobResource::canCreate(),
            'createJobUrl' => JobResource::getUrl('create'),
            'applicationsUrl' => ApplicationResource::getUrl(),
            'aiAssistantUrl' => CompanyAiAssistant::getUrl(),
            'canManagePortal' => CompanyPortalSettings::canAccess(),
            'portalSettingsUrl' => CompanyPortalSettings::getUrl(),
        ];
    }
}
