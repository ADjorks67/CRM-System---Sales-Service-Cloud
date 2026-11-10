<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionAddOnCharge;
use App\Models\User;
use App\Services\Billing\AddOnActivationService;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    config([
        'services.paystack.secret_key' => 'sk_test_dummy',
        'services.paystack.public_key' => 'pk_test_dummy',
        'services.paystack.base_url' => 'https://api.paystack.co',
    ]);
});

test('extra branches stay pending until paystack verifies payment', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id,
        'slug' => 'main-branch',
        'is_primary' => true,
        'status' => 'live',
        'activated_at' => now(),
        'name' => 'Main',
        'city' => 'Accra',
    ]);

    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'data' => [
                'authorization_url' => 'https://paystack.test/checkout',
                'access_code' => 'access_extra',
                'reference' => 'ignored',
            ],
        ], 200),
    ]);

    $this->actingAs($owner)
        ->post(route('branches.store'), [
            'name' => 'East Legon',
            'city' => 'Accra',
        ])
        ->assertRedirect();

    $branch = Branch::withoutGlobalScopes()
        ->where('tenant_id', $shop->id)
        ->where('name', 'East Legon')
        ->first();

    expect($branch)->not->toBeNull()
        ->and($branch->status)->toBe('pending');

    $this->actingAs($owner)
        ->get(route('branches.confirm-payment.show', $branch))
        ->assertOk()
        ->assertSee('Confirm extra branch');

    $this->actingAs($owner)
        ->post(route('branches.confirm-payment', $branch))
        ->assertRedirect('https://paystack.test/checkout');

    $charge = SubscriptionAddOnCharge::query()->where('branch_id', $branch->id)->first();
    expect($charge)->not->toBeNull()
        ->and($charge->status)->toBe('pending')
        ->and($branch->fresh()->status)->toBe('pending');

    app(AddOnActivationService::class)->activateFromVerifiedCharge($charge, [
        'status' => 'success',
        'amount' => (int) round(((float) $charge->amount_ghs) * 100),
        'currency' => 'GHS',
        'reference' => $charge->reference,
        'metadata' => ['tenant_id' => $shop->id, 'purpose' => 'relata_add_on'],
    ]);

    expect($branch->fresh()->status)->toBe('live')
        ->and($charge->fresh()->status)->toBe('paid');
});

test('assistant cannot open branches', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);

    $this->actingAs($assistant)
        ->get(route('branches.index'))
        ->assertForbidden();
});

test('starter cannot create a fourth branch beyond one plus two extras', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $subscription = app(EntitlementService::class)->ensureStarterSubscription($shop);
    $subscription->forceFill(['extra_branches' => 2])->save();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    foreach (['Main', 'East', 'West'] as $i => $name) {
        Branch::withoutGlobalScopes()->create([
            'tenant_id' => $shop->id,
            'slug' => 'b-'.$i,
            'is_primary' => $i === 0,
            'status' => 'live',
            'activated_at' => now(),
            'name' => $name,
            'city' => 'Accra',
        ]);
    }

    $this->actingAs($owner)
        ->post(route('branches.store'), [
            'name' => 'Fourth',
            'city' => 'Accra',
        ])
        ->assertSessionHasErrors('branch');
});

test('growth included branches become live without paystack', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    config([
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
        'relata.plans.growth.branch_limit' => 10,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'extra_branches' => 0,
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id,
        'slug' => 'main',
        'is_primary' => true,
        'status' => 'live',
        'activated_at' => now(),
        'name' => 'Main',
    ]);

    $this->actingAs($owner)
        ->post(route('branches.store'), ['name' => 'Kumasi', 'city' => 'Kumasi'])
        ->assertRedirect(route('branches.index'));

    expect(Branch::withoutGlobalScopes()->where('tenant_id', $shop->id)->where('name', 'Kumasi')->value('status'))
        ->toBe('live');
});
