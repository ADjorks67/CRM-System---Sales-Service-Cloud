<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('shop owner can view insights totals', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    PrintOrder::factory()->count(2)->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 40,
    ]);

    $this->actingAs($owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertSee('Insights', false)
        ->assertSee('Orders received', false);
});

test('shop assistant cannot view insights', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);

    $this->actingAs($assistant)
        ->get(route('insights.index'))
        ->assertForbidden();
});
