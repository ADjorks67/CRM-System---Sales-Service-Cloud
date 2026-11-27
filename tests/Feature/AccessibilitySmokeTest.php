<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guest login page has skip link labelled fields and csrf token', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Skip to main content', false)
        ->assertSee('id="main-content"', false)
        ->assertSee('for="email"', false)
        ->assertSee('for="password"', false)
        ->assertSee('name="_token"', false);
});

test('authenticated layout exposes primary nav landmark and skip link', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($user)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('Skip to main content', false)
        ->assertSee('aria-label="Primary"', false)
        ->assertSee('id="main-content"', false)
        ->assertSee('role="search"', false);
});

test('manual order form fields are labelled for screen readers', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($user)
        ->get(route('orders.manual.create'))
        ->assertOk()
        ->assertSee('<label', false);
});
