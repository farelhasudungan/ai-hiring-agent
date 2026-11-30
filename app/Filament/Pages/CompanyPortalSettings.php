<?php

namespace App\Filament\Pages;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanySubdomain;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CompanyPortalSettings extends Page
{
    protected static ?string $title = 'Domain & Portal Karier';

    protected static ?string $navigationLabel = 'Portal Karier';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected string $view = 'filament.pages.company-portal-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public string $portalUrl = '';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->company_id !== null && $user->role === 'admin';
    }

    public function mount(): void
    {
        $company = $this->currentCompany();

        $this->form->fill([
            'name' => $company->name,
            'slug' => $company->slug,
            'tagline' => $company->tagline,
            'about' => $company->about,
            'website_url' => $company->website_url,
        ]);

        $this->portalUrl = $company->portalUrl();
    }

    public function form(Schema $schema): Schema
    {
        $companyId = Filament::auth()->user()?->company_id;

        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Nama perusahaan')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->label('Subdomain portal karier')
                    ->required()
                    ->maxLength(63)
                    ->suffix('.'.CompanySubdomain::baseDomain())
                    ->dehydrateStateUsing(fn (?string $state): string => Str::lower(trim((string) $state)))
                    ->rules([
                        'regex:'.CompanySubdomain::SLUG_REGEX,
                        Rule::notIn(CompanySubdomain::reserved()),
                        Rule::unique(Company::class, 'slug')->ignore($companyId),
                    ])
                    ->validationMessages([
                        'regex' => 'Subdomain hanya boleh berisi huruf kecil, angka, dan tanda hubung (tanpa diawali/diakhiri tanda hubung).',
                        'not_in' => 'Subdomain ini dicadangkan oleh sistem. Silakan pilih nama lain.',
                        'unique' => 'Subdomain ini sudah digunakan oleh perusahaan lain.',
                    ])
                    ->helperText('Kandidat dapat melihat semua lowongan terbuka di subdomain ini.'),
                TextInput::make('tagline')
                    ->label('Tagline portal karier')
                    ->placeholder('Contoh: Bangun masa depan AI bersama kami.')
                    ->maxLength(255)
                    ->columnSpanFull(),
                Textarea::make('about')
                    ->label('Tentang perusahaan')
                    ->rows(4)
                    ->maxLength(3000)
                    ->placeholder('Ceritakan singkat mengenai misi, budaya kerja, dan tim Anda.')
                    ->columnSpanFull(),
                TextInput::make('website_url')
                    ->label('Situs web perusahaan')
                    ->url()
                    ->placeholder('https://perusahaan.com')
                    ->rules(['nullable', 'url:http,https'])
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Simpan pengaturan portal')
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $company = $this->currentCompany();

        $company->name = trim((string) $state['name']);
        $company->slug = Str::lower(trim((string) $state['slug']));
        $company->tagline = filled($state['tagline'] ?? null) ? trim((string) $state['tagline']) : null;
        $company->about = filled($state['about'] ?? null) ? trim((string) $state['about']) : null;
        $company->website_url = filled($state['website_url'] ?? null) ? trim((string) $state['website_url']) : null;
        $company->save();

        $this->portalUrl = $company->portalUrl();

        Notification::make()
            ->success()
            ->title('Pengaturan portal karier berhasil disimpan.')
            ->send();
    }

    protected function currentCompany(): Company
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->company_id !== null, 403);

        return Company::query()->findOrFail($user->company_id);
    }
}
