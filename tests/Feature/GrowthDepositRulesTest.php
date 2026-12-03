<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use App\Services\Orders\DepositGateService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

test('design job deposit rule blocks production until paid', function (): void {
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'settings' => [
            'deposit_percent' => 0,
            'deposit_rules' => ['design' => 50, 'photocopy' => 0],
            'payment_methods' => ['mobile_money' => true, 'paystack_link' => true],
            'momo_number' => '0240000000',
            'paystack_payment_link' => 'https://pay.example.com/shop',
            'paystack_payment_label' => 'Pay with Paystack',
        ],
    ]);
    $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $growthPlan->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'design',
        'quoted_amount' => 200,
        'amount_paid' => 0,
        'tracking_token' => 'dep-token-1',
        'status' => PrintOrderStatus::Confirmed,
    ]);

    $gate = app(DepositGateService::class);
    expect($gate->depositRequiredAmount($order, $shop))->toBe(100.0);

    expect(fn () => $gate->assertCanEnterProduction($order, $shop))
        ->toThrow(ValidationException::class);

    $copy = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'photocopy',
        'quoted_amount' => 50,
        'amount_paid' => 0,
        'status' => PrintOrderStatus::Confirmed,
    ]);
    $gate->assertCanEnterProduction($copy, $shop);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 'dep-token-1']))
        ->assertOk()
        ->assertSee('Pay with Paystack')
        ->assertSee('https://pay.example.com/shop')
        ->assertSee('Relata does not take or hold your money');
});

test('owner can override deposit percent on an order', function (): void {
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'settings' => ['deposit_rules' => ['design' => 50]],
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'design',
        'quoted_amount' => 100,
    ]);

    $this->actingAs($owner)
        ->post(route('orders.deposit-override', $order), ['deposit_override_percent' => 10])
        ->assertRedirect();

    expect((float) $order->fresh()->deposit_override_percent)->toBe(10.0)
        ->and(app(DepositGateService::class)->depositRequiredAmount($order->fresh(), $shop))->toBe(10.0);
});
