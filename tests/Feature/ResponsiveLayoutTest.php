<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('public pages declare a mobile viewport with safe-area support', function () {
    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"', false);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('viewport-fit=cover', false);
});

test('app layout ships the mobile drawer and responsive table hooks', function () {
    $shop = Company::factory()->create(['setup_completed' => true, 'slug' => 'test-shop']);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::NewRequest,
        'reference' => 'RL-TEST1',
    ]);

    $this->actingAs($owner)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('viewport-fit=cover', false)
        ->assertSee('id="crm-sidebar-backdrop"', false)
        ->assertSee('crm-table-cards', false)
        ->assertSee('data-label="Reference"', false);

    $this->actingAs($owner)
        ->get(route('customers.index'))
        ->assertOk()
        ->assertSee('crm-table-cards', false);
});

test('public tracking page stacks progress steps for small screens', function () {
    $shop = Company::factory()->create(['setup_completed' => true, 'slug' => 'track-shop']);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Production,
        'tracking_token' => 'responsive-track-token',
    ]);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('viewport-fit=cover', false)
        ->assertSee('flex-col gap-2 sm:flex-row sm:flex-wrap', false);
});
