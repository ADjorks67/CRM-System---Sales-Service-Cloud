<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests can view the welcome page', function () {
    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('Welcome to Relata', false)
        ->assertSee('How it works', false)
        ->assertSee('What you can do', false)
        ->assertSee('Follow every deal from first contact to close', false);
});

test('welcome asks guests to set up Relata when no administrator exists', function () {
    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('Set up Relata', false)
        ->assertDontSee('>Log in<', false);
});

test('welcome asks guests to log in when an administrator exists', function () {
    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('Log in', false)
        ->assertDontSee('Set up Relata', false);
});
