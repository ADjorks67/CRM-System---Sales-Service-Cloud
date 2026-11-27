<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('tenant scope hides another shop orders', function (): void {
    $shopA = Company::factory()->create(['slug' => 'shop-a']);
    $shopB = Company::factory()->create(['slug' => 'shop-b']);

    $orderA = PrintOrder::factory()->create(['tenant_id' => $shopA->id]);
    $orderB = PrintOrder::factory()->create(['tenant_id' => $shopB->id]);

    $context = app(TenantContext::class);

    $visibleToA = $context->runAs($shopA->id, fn () => PrintOrder::query()->pluck('id')->all());
    $visibleToB = $context->runAs($shopB->id, fn () => PrintOrder::query()->pluck('id')->all());

    expect($visibleToA)->toContain($orderA->id)->not->toContain($orderB->id);
    expect($visibleToB)->toContain($orderB->id)->not->toContain($orderA->id);
});

test('authenticated user cannot load another tenant order on today poll', function (): void {
    $shopA = Company::factory()->create(['slug' => 'alpha-print', 'setup_completed' => true]);
    $shopB = Company::factory()->create(['slug' => 'beta-print', 'setup_completed' => true]);

    $userA = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shopA->id]);
    PrintOrder::factory()->create(['tenant_id' => $shopB->id]);

    $this->actingAs($userA)
        ->getJson(route('today.poll'))
        ->assertOk()
        ->assertJsonPath('new_orders', []);
});

test('public tracking token cannot open another shops order', function (): void {
    $shopA = Company::factory()->create(['slug' => 'ink-house', 'setup_completed' => true]);
    $shopB = Company::factory()->create(['slug' => 'press-lane', 'setup_completed' => true]);

    $orderB = PrintOrder::factory()->create(['tenant_id' => $shopB->id]);

    $this->get(route('public.orders.track', [
        'shop' => $shopA->slug,
        'token' => $orderB->tracking_token,
    ]))->assertNotFound();
});

test('creating a tenant model without context fails closed on read', function (): void {
    app(TenantContext::class)->clear();

    expect(PrintOrder::query()->count())->toBe(0);
    expect(Branch::query()->count())->toBe(0);
    expect(Customer::query()->count())->toBe(0);
});
