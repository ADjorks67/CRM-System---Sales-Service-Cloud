<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('login shows the Relata lockup and tagline above the form', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Relata', false)
        ->assertSee('Every relationship, in one place', false)
        ->assertSee('aria-label="Relata"', false)
        ->assertSee('favicon.svg', false);
});

test('the signed-in header links the Relata mark home', function () {
    $user = User::factory()->withRole(RoleSlug::SalesRepresentative->value)->create();

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertOk()
        ->assertSee('relata-header-link', false)
        ->assertSee(route('welcome'), false)
        ->assertSee('aria-label="Relata"', false);
});
