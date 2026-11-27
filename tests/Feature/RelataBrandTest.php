<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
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
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($user)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('relata-header-link', false)
        ->assertSee('aria-label="Relata"', false);
});
