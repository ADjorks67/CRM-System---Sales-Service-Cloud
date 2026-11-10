<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.starter.price_ghs' => 60,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

test('pending subscription cannot open today dashboard', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->pending()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($owner)
        ->get(route('today'))
        ->assertRedirect(route('billing.index'));
});

test('starter shop cannot access growth quotations route', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($owner)
        ->get(route('quotations.index'))
        ->assertRedirect(route('billing.index'));

    $this->actingAs($owner)
        ->post(route('quotations.store'), ['total' => 100])
        ->assertRedirect(route('billing.index'));
});

test('active growth shop can open quotations', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
    ]);

    $this->actingAs($owner)
        ->get(route('quotations.index'))
        ->assertOk();
});

test('poll endpoint stays tenant scoped and requires auth', function (): void {
    $this->getJson(route('today.poll'))->assertUnauthorized();

    $shopA = Company::factory()->create();
    $shopB = Company::factory()->create();
    $ownerA = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shopA->id]);
    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shopA->id, 'plan_id' => $plan->id]);
    Subscription::factory()->active()->create(['tenant_id' => $shopB->id, 'plan_id' => $plan->id]);

    PrintOrder::factory()->create([
        'tenant_id' => $shopB->id,
        'status' => PrintOrderStatus::NewRequest,
    ]);

    $response = $this->actingAs($ownerA)->getJson(route('today.poll'));
    $response->assertOk();
    expect($response->json('new_request_count'))->toBe(0);
});
