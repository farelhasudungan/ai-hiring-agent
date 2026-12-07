<?php

use App\Filament\Widgets\CompanyQuickActionsWidget;
use App\Filament\Widgets\HiringOverviewStats;
use App\Filament\Widgets\RecentApplicationsWidget;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.env' => 'local']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

test('dashboard widgets display tenant-scoped hiring stats, quick actions, and recent applications', function () {
    $mercor = Company::factory()->create(['name' => 'Mercor', 'slug' => 'mercor']);
    $otherCompany = Company::factory()->create(['name' => 'OtherCo', 'slug' => 'otherco']);

    $admin = User::factory()->create(['company_id' => $mercor->id, 'role' => 'admin']);

    $openJob = Job::factory()->create(['company_id' => $mercor->id, 'title' => 'AI Engineer', 'status' => 'open']);
    Job::factory()->create(['company_id' => $mercor->id, 'status' => 'draft']);
    $otherJob = Job::factory()->create(['company_id' => $otherCompany->id, 'title' => 'Secret Role', 'status' => 'open']);

    $ownCandidate = Candidate::factory()->create(['company_id' => $mercor->id, 'full_name' => 'Farrel Limbong']);
    $ownApp = Application::factory()->create([
        'company_id' => $mercor->id,
        'job_id' => $openJob->id,
        'candidate_id' => $ownCandidate->id,
        'status' => 'shortlisted',
        'latest_match_score' => 88,
    ]);

    $otherCandidate = Candidate::factory()->create(['company_id' => $otherCompany->id, 'full_name' => 'Hidden Rival']);
    $otherApp = Application::factory()->create([
        'company_id' => $otherCompany->id,
        'job_id' => $otherJob->id,
        'candidate_id' => $otherCandidate->id,
        'status' => 'received',
    ]);

    $this->actingAs($admin)
        ->get(route('filament.admin.pages.dashboard'))
        ->assertOk()
        ->assertSee('Lowongan aktif')
        ->assertSee('Total lamaran')
        ->assertSee('Mercor')
        ->assertSee('Lamaran terbaru');

    Livewire::actingAs($admin)->test(HiringOverviewStats::class)
        ->assertSee('2 total lowongan')
        ->assertSee('Rata-rata skor 88/100');

    Livewire::actingAs($admin)->test(CompanyQuickActionsWidget::class)
        ->assertSee('Mercor')
        ->assertSee($mercor->subdomainHost())
        ->assertSee('Buat lowongan')
        ->assertSee('Tanya Asisten AI');

    Livewire::actingAs($admin)->test(RecentApplicationsWidget::class)
        ->assertCanSeeTableRecords([$ownApp])
        ->assertCanNotSeeTableRecords([$otherApp])
        ->assertSee('Farrel Limbong')
        ->assertSee('88%')
        ->assertDontSee('Hidden Rival');
});
