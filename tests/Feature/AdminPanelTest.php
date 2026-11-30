<?php

use App\Models\User;

test('guests can view the admin login page', function () {
    $response = $this->get(route('filament.admin.auth.login'));

    $response->assertOk()
        ->assertSee('Email address')
        ->assertSee('Password');
});

test('guests are redirected to login when accessing the admin dashboard', function () {
    $response = $this->get(route('filament.admin.pages.dashboard'));

    $response->assertRedirectToRoute('filament.admin.auth.login');
});

test('guests see sign in and get started links in the main navbar', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Sign In')
        ->assertSee('Get started')
        ->assertDontSee('Sign Out')
        ->assertDontSee('href="'.route('filament.admin.pages.dashboard').'"', false);
});

test('authenticated users see dashboard and sign out instead of sign in and get started', function () {
    $user = User::factory()->make(['id' => 1, 'company_id' => 1, 'role' => 'admin']);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('href="'.route('filament.admin.pages.dashboard').'"', false)
        ->assertSee('Sign Out')
        ->assertSee('action="'.route('filament.admin.auth.logout').'"', false)
        ->assertDontSee('Sign In')
        ->assertDontSee('Get started');
});

test('the Filament admin dashboard loads the Roku custom theme and brand wordmark', function () {
    config(['app.env' => 'local']);
    $user = User::factory()->make(['id' => 1, 'company_id' => 1, 'role' => 'admin']);

    $this->actingAs($user)
        ->get(route('filament.admin.pages.dashboard'))
        ->assertOk()
        ->assertSee('roku-brand-logo', false)
        ->assertSee('Source+Serif+4', false);
});
