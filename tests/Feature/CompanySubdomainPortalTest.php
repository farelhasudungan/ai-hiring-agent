<?php

use App\Filament\Auth\Register;
use App\Filament\Pages\CompanyPortalSettings;
use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Support\CompanySubdomain;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.env' => 'local']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

test('registering a company generates a clean subdomain slug and handles collisions', function () {
    Livewire::test(Register::class)
        ->set('data.email', 'founder@mercor.com')
        ->call('nextStep')
        ->set('data.name', 'Founder One')
        ->set('data.password', 'secure-password')
        ->call('nextStep')
        ->set('data.company_name', 'Mercor')
        ->call('register')
        ->assertHasNoErrors();

    $first = Company::query()->where('name', 'Mercor')->sole();
    expect($first->slug)->toBe('mercor');

    auth()->logout();

    Livewire::test(Register::class)
        ->set('data.email', 'second@mercor.com')
        ->call('nextStep')
        ->set('data.name', 'Founder Two')
        ->set('data.password', 'secure-password')
        ->call('nextStep')
        ->set('data.company_name', 'Mercor')
        ->call('register')
        ->assertHasNoErrors();

    expect(Company::query()->where('slug', 'mercor-2')->exists())->toBeTrue();
});

test('registration allows choosing a custom subdomain and rejects reserved or taken slugs', function (string $slug, string $errorRule) {
    Company::factory()->create(['slug' => 'taken-co']);

    Livewire::test(Register::class)
        ->set('data.email', 'founder@example.com')
        ->call('nextStep')
        ->set('data.name', 'Nadia')
        ->set('data.password', 'secure-password')
        ->call('nextStep')
        ->set('data.company_name', 'Example Corp')
        ->set('data.company_slug', $slug)
        ->call('register')
        ->assertHasErrors(['data.company_slug' => $errorRule]);

    $this->assertDatabaseCount('users', 0);
})->with([
    'reserved admin' => ['admin', 'not_in'],
    'reserved www' => ['www', 'not_in'],
    'already taken' => ['taken-co', 'unique'],
    'invalid characters' => ['bad_slug!', 'regex'],
    'leading hyphen' => ['-mercor', 'regex'],
]);

test('company registration accepts a valid custom subdomain slug', function () {
    Livewire::test(Register::class)
        ->set('data.email', 'founder@acme.com')
        ->call('nextStep')
        ->set('data.name', 'Nadia')
        ->set('data.password', 'secure-password')
        ->call('nextStep')
        ->set('data.company_name', 'Acme Innovations Ltd.')
        ->set('data.company_slug', 'ACME-HQ')
        ->call('register')
        ->assertHasNoErrors();

    expect(Company::query()->sole()->slug)->toBe('acme-hq');
});

test('company subdomain career portal lists only open jobs for that company and supports filtering', function () {
    $mercor = Company::factory()->create([
        'name' => 'Mercor',
        'slug' => 'mercor',
        'tagline' => 'Hire exceptional talent with AI.',
    ]);
    $otherCompany = Company::factory()->create(['name' => 'OtherCo', 'slug' => 'otherco']);

    $openEng = Job::factory()->create([
        'company_id' => $mercor->id,
        'title' => 'Senior AI Engineer',
        'department' => 'Engineering',
        'location' => 'Remote',
        'status' => 'open',
    ]);
    $openDesign = Job::factory()->create([
        'company_id' => $mercor->id,
        'title' => 'Product Designer',
        'department' => 'Design',
        'location' => 'Jakarta',
        'status' => 'open',
    ]);
    $draftJob = Job::factory()->create([
        'company_id' => $mercor->id,
        'title' => 'Confidential Draft Role',
        'status' => 'draft',
    ]);
    $otherJob = Job::factory()->create([
        'company_id' => $otherCompany->id,
        'title' => 'OtherCo Backend Role',
        'status' => 'open',
    ]);

    $portalUrl = route('company.portal', $mercor);

    $this->get($portalUrl)
        ->assertOk()
        ->assertSee('Mercor')
        ->assertSee('Hire exceptional talent with AI.')
        ->assertSee($openEng->title)
        ->assertSee($openDesign->title)
        ->assertDontSee($draftJob->title)
        ->assertDontSee($otherJob->title);

    $this->get($portalUrl.'?department=Engineering')
        ->assertOk()
        ->assertSee($openEng->title)
        ->assertDontSee($openDesign->title);

    $this->get($portalUrl.'?q=Designer')
        ->assertOk()
        ->assertSee($openDesign->title)
        ->assertDontSee($openEng->title);

    $this->get($portalUrl.'?location=Jakarta')
        ->assertOk()
        ->assertSee($openDesign->title)
        ->assertDontSee($openEng->title);
});

test('unknown and reserved subdomains return 404 while root domain serves the landing page', function () {
    $base = CompanySubdomain::baseDomain();

    $this->get("http://does-not-exist.{$base}/")->assertNotFound();
    $this->get("http://www.{$base}/")->assertNotFound();
    $this->get(CompanySubdomain::rootUrl())->assertOk()->assertSee('roku');
});

test('company subdomain job detail page enforces company ownership and open status', function () {
    $mercor = Company::factory()->create(['name' => 'Mercor', 'slug' => 'mercor']);
    $otherCompany = Company::factory()->create(['name' => 'OtherCo', 'slug' => 'otherco']);

    $openJob = Job::factory()->create([
        'company_id' => $mercor->id,
        'title' => 'Staff ML Engineer',
        'description' => 'Build frontier hiring intelligence.',
        'status' => 'open',
    ]);
    $draftJob = Job::factory()->create(['company_id' => $mercor->id, 'status' => 'draft']);
    $otherJob = Job::factory()->create(['company_id' => $otherCompany->id, 'status' => 'open']);

    $this->get(route('company.jobs.show', ['company' => $mercor, 'job' => $openJob]))
        ->assertOk()
        ->assertSee('Staff ML Engineer')
        ->assertSee('Build frontier hiring intelligence.')
        ->assertSee(route('company.jobs.apply', ['company' => $mercor, 'job' => $openJob]), false);

    $this->get(route('company.jobs.show', ['company' => $mercor, 'job' => $draftJob]))->assertNotFound();
    $this->get(route('company.jobs.show', ['company' => $mercor, 'job' => $otherJob]))->assertNotFound();
});

test('company subdomain application endpoints accept own open jobs and reject cross-tenant jobs', function () {
    Storage::fake('r2');

    $mercor = Company::factory()->create(['name' => 'Mercor', 'slug' => 'mercor']);
    $otherCompany = Company::factory()->create(['name' => 'OtherCo', 'slug' => 'otherco']);

    $mercorJob = Job::factory()->create(['company_id' => $mercor->id, 'title' => 'AI Researcher', 'status' => 'open']);
    $otherJob = Job::factory()->create(['company_id' => $otherCompany->id, 'title' => 'Other Role', 'status' => 'open']);

    $this->get(route('company.jobs.apply', ['company' => $mercor, 'job' => $otherJob]))->assertNotFound();
    $this->post(route('company.jobs.applications.store', ['company' => $mercor, 'job' => $otherJob]), [
        'full_name' => 'Nadia Putri',
        'email' => 'nadia@example.com',
        'phone' => '+628123456789',
        'resume' => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\n%%EOF"),
        'consent' => '1',
    ])->assertNotFound();

    $applyUrl = route('company.jobs.apply', ['company' => $mercor, 'job' => $mercorJob]);
    $storeUrl = route('company.jobs.applications.store', ['company' => $mercor, 'job' => $mercorJob]);

    $this->get($applyUrl)
        ->assertOk()
        ->assertSee('Mercor')
        ->assertSee('AI Researcher');

    $this->post($storeUrl, [
        'full_name' => 'Nadia Putri',
        'email' => 'nadia@example.com',
        'phone' => '+628123456789',
        'resume' => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\n%%EOF"),
        'consent' => '1',
    ])->assertRedirect($applyUrl)->assertSessionHas('application_submitted', true);

    $application = Application::query()->sole();
    expect($application->company_id)->toBe($mercor->id);
    expect($application->job_id)->toBe($mercorJob->id);
});

test('company admin can update subdomain and portal profile while non admins are forbidden', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $viewer = User::factory()->create(['company_id' => $admin->company_id, 'role' => 'viewer']);
    $otherCompany = Company::factory()->create(['slug' => 'taken-slug']);

    $this->actingAs($viewer);
    expect(CompanyPortalSettings::canAccess())->toBeFalse();
    Livewire::actingAs($viewer)->test(CompanyPortalSettings::class)->assertForbidden();

    Livewire::actingAs($admin)->test(CompanyPortalSettings::class)
        ->assertOk()
        ->set('data.slug', 'taken-slug')
        ->call('save')
        ->assertHasErrors('data.slug')
        ->set('data.name', 'Mercor AI')
        ->set('data.slug', 'mercor-ai')
        ->set('data.tagline', 'Recruiting built for speed.')
        ->set('data.about', 'We connect engineers with leading AI labs.')
        ->set('data.website_url', 'https://mercor.example.com')
        ->call('save')
        ->assertHasNoErrors();

    $company = $admin->company->fresh();
    expect($company->name)->toBe('Mercor AI');
    expect($company->slug)->toBe('mercor-ai');
    expect($company->tagline)->toBe('Recruiting built for speed.');
    expect($company->about)->toBe('We connect engineers with leading AI labs.');
    expect($company->website_url)->toBe('https://mercor.example.com');
});
