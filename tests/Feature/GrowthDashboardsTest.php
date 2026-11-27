<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\ShopReportPreset;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

test('growth owner can open role dashboard and export csv', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);
    PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($owner)->get(route('growth.dashboard'))->assertOk()->assertSee('Owner dashboard');
    $this->actingAs($owner)->get(route('growth.exports.orders'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

test('designer dashboard is forbidden to cashier', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $cashier = User::factory()->withRole(RoleSlug::Cashier->value)->create([
        'company_id' => $shop->id,
        'branch_id' => Branch::factory()->create(['tenant_id' => $shop->id])->id,
    ]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    $this->actingAs($cashier)->get(route('growth.design'))->assertForbidden();
    $this->actingAs($cashier)->get(route('growth.cashier'))->assertOk();
});

test('owner can save and delete insights report presets', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    $this->actingAs($owner)
        ->post(route('growth.report-presets.store'), [
            'name' => 'Month view',
            'report_key' => 'insights',
            'filters' => ['period' => 'month'],
        ])
        ->assertRedirect();

    $preset = ShopReportPreset::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect($preset->name)->toBe('Month view');

    $this->actingAs($owner)
        ->delete(route('growth.report-presets.destroy', $preset))
        ->assertRedirect();

    expect(ShopReportPreset::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(0);
});
