<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests see the welcome page at the site root', function () {
    expect(route('welcome', absolute: false))->toBe('/');

    $this->get('/')
        ->assertOk()
        ->assertSee('Welcome to Relata', false)
        ->assertSee('How it works', false)
        ->assertSee('What you can do', false)
        ->assertSee('Follow every deal from first contact to close', false)
        ->assertSee('Revenue by source', false)
        ->assertSee('class="btn btn-primary"', false);
});

test('the legacy welcome path redirects to the site root', function () {
    $this->get('/welcome')
        ->assertStatus(301)
        ->assertRedirect('/');
});

test('welcome asks guests to set up Relata when no administrator exists', function () {
    $continueUrl = \Illuminate\Support\Facades\Route::has('setup') ? route('setup') : route('login');

    $this->get('/')
        ->assertOk()
        ->assertSee('Set up Relata', false)
        ->assertSee($continueUrl, false)
        ->assertDontSee('>Log in<', false);
});

test('welcome asks guests to log in when an administrator exists', function () {
    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->get('/')
        ->assertOk()
        ->assertSee('Log in', false)
        ->assertDontSee('Set up Relata', false);
});
