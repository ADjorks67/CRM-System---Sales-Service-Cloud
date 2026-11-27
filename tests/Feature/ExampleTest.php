<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests see the welcome page instead of the dashboard', function () {
    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('Every Printing Order. Every Customer. Everything in One Place.', false);
});

test('shop users are redirected from the root to today', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertRedirect(route('today'));
});

test('chart blade component renders registration hook', function () {
    $html = view('components.chart', [
        'type' => 'donut',
        'config' => [
            'labels' => ['A', 'B'],
            'values' => [1, 2],
        ],
    ])->render();

    expect($html)->toContain('data-crm-chart="donut"');
});
