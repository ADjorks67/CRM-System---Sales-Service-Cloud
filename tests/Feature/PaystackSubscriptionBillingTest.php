<?php

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\PaystackWebhookEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'services.paystack.secret_key' => 'sk_test_relata',
        'services.paystack.public_key' => 'pk_test_relata',
        'services.paystack.base_url' => 'https://api.paystack.co',
        'relata.plans.starter.price_ghs' => 60,
        'relata.plans.growth.price_ghs' => null,
        'relata.plans.growth.checkout_enabled' => false,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

function ownerWithPendingShop(string $planCode = 'starter'): array
{
    $plan = Plan::query()->where('code', $planCode)->firstOrFail();
    $shop = Company::factory()->create(['setup_completed' => false]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $subscription = Subscription::factory()->pending()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);

    return compact('shop', 'owner', 'subscription', 'plan');
}

test('registration creates one tenant with pending subscription and does not activate without payment', function (): void {
    $this->post(route('register.shop.store'), [
        'shop_name' => 'Pay Press',
        'name' => 'Owner',
        'email' => 'owner-pay@example.com',
        'phone' => '0241112233',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'plan_code' => 'starter',
        'consent' => '1',
    ])->assertRedirect(route('verification.notice'));

    $company = Company::query()->where('name', 'Pay Press')->first();
    $owner = User::query()->where('email', 'owner-pay@example.com')->first();
    expect($company)->not->toBeNull()
        ->and(Company::query()->where('name', 'Pay Press')->count())->toBe(1)
        ->and($company->subscription)->not->toBeNull()
        ->and($company->subscription->status)->toBe(SubscriptionStatus::Pending->value)
        ->and($company->subscription->plan->code)->toBe('starter')
        ->and($owner?->email_verified_at)->toBeNull();
});

test('growth checkout is disabled until growth price is configured', function (): void {
    ['owner' => $owner] = ownerWithPendingShop();

    $this->actingAs($owner)
        ->post(route('billing.checkout'), ['plan_code' => 'growth'])
        ->assertRedirect()
        ->assertSessionHasErrors('plan');
});

test('checkout initializes paystack and reuses the same tenant', function (): void {
    ['shop' => $shop, 'owner' => $owner, 'plan' => $plan] = ownerWithPendingShop();

    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'message' => 'Authorization URL created',
            'data' => [
                'authorization_url' => 'https://checkout.paystack.com/test-auth',
                'access_code' => 'access_test',
                'reference' => 'will-be-overridden',
            ],
        ], 200),
    ]);

    $this->actingAs($owner)
        ->post(route('billing.checkout'), ['plan_code' => 'starter'])
        ->assertRedirect('https://checkout.paystack.com/test-auth');

    expect(SubscriptionCheckout::query()->where('tenant_id', $shop->id)->count())->toBe(1)
        ->and(Company::query()->whereKey($shop->id)->count())->toBe(1);

    $checkout = SubscriptionCheckout::query()->where('tenant_id', $shop->id)->first();
    expect((float) $checkout->amount)->toBe(60.0)
        ->and($checkout->currency)->toBe('GHS')
        ->and((int) $checkout->plan_id)->toBe((int) $plan->id)
        ->and($checkout->status)->toBe('pending');
});

test('webhook with invalid signature is rejected', function (): void {
    $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'x']]);

    $this->call(
        'POST',
        route('webhooks.paystack'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => 'bad-signature',
        ],
        $payload
    )->assertUnauthorized();
});

test('successful webhook verifies with paystack and activates subscription idempotently', function (): void {
    ['shop' => $shop, 'owner' => $owner, 'plan' => $plan] = ownerWithPendingShop();

    $checkout = SubscriptionCheckout::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'initiated_by_user_id' => $owner->id,
        'reference' => 'relata_sub_ok_1',
        'amount' => 60,
        'currency' => 'GHS',
        'status' => 'pending',
        'metadata' => ['tenant_id' => $shop->id, 'plan_id' => $plan->id, 'plan_code' => 'starter'],
    ]);

    $verified = [
        'status' => 'success',
        'reference' => 'relata_sub_ok_1',
        'amount' => 6000,
        'currency' => 'GHS',
        'paid_at' => now()->toIso8601String(),
        'metadata' => [
            'tenant_id' => $shop->id,
            'plan_id' => $plan->id,
            'plan_code' => 'starter',
            'purpose' => 'relata_subscription',
        ],
        'customer' => ['customer_code' => 'CUS_test'],
        'id' => 998877,
    ];

    Http::fake([
        'api.paystack.co/transaction/verify/*' => Http::response([
            'status' => true,
            'message' => 'Verification successful',
            'data' => $verified,
        ], 200),
    ]);

    $payload = json_encode([
        'event' => 'charge.success',
        'data' => $verified,
    ]);
    $signature = hash_hmac('sha512', $payload, 'sk_test_relata');

    $this->call(
        'POST',
        route('webhooks.paystack'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ],
        $payload
    )->assertOk()->assertJson(['status' => 'ok']);

    $subscription = Subscription::query()->where('tenant_id', $shop->id)->first();
    expect($checkout->fresh()->status)->toBe('paid')
        ->and($subscription->status)->toBe(SubscriptionStatus::Active->value)
        ->and((int) $subscription->plan_id)->toBe((int) $plan->id)
        ->and($subscription->last_payment_reference)->toBe('relata_sub_ok_1');

    // Duplicate webhook must not extend twice / create duplicate events processing side effects.
    $endsAt = $subscription->ends_at?->toIso8601String();

    $this->call(
        'POST',
        route('webhooks.paystack'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ],
        $payload
    )->assertOk();

    expect(PaystackWebhookEvent::query()->where('reference', 'relata_sub_ok_1')->count())->toBe(1)
        ->and($subscription->fresh()->ends_at?->toIso8601String())->toBe($endsAt)
        ->and(Subscription::query()->where('tenant_id', $shop->id)->count())->toBe(1);
});

test('webhook rejects amount mismatch without activating', function (): void {
    ['shop' => $shop, 'owner' => $owner, 'plan' => $plan] = ownerWithPendingShop();

    SubscriptionCheckout::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'initiated_by_user_id' => $owner->id,
        'reference' => 'relata_sub_bad_amt',
        'amount' => 60,
        'currency' => 'GHS',
        'status' => 'pending',
    ]);

    $verified = [
        'id' => 112233,
        'status' => 'success',
        'reference' => 'relata_sub_bad_amt',
        'amount' => 1000,
        'currency' => 'GHS',
        'metadata' => ['tenant_id' => $shop->id, 'plan_id' => $plan->id],
    ];

    Http::fake([
        'api.paystack.co/transaction/verify/*' => Http::response([
            'status' => true,
            'data' => $verified,
        ], 200),
    ]);

    $payload = json_encode(['event' => 'charge.success', 'data' => $verified]);
    $signature = hash_hmac('sha512', $payload, 'sk_test_relata');

    $this->call(
        'POST',
        route('webhooks.paystack'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ],
        $payload
    )->assertOk();

    expect(Subscription::query()->where('tenant_id', $shop->id)->value('status'))
        ->toBe(SubscriptionStatus::Failed->value);
});

test('callback does not trust query params alone when verification is pending', function (): void {
    ['shop' => $shop, 'owner' => $owner, 'plan' => $plan] = ownerWithPendingShop();

    SubscriptionCheckout::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'reference' => 'relata_sub_pending_cb',
        'amount' => 60,
        'currency' => 'GHS',
        'status' => 'pending',
    ]);

    Http::fake([
        'api.paystack.co/transaction/verify/*' => Http::response([
            'status' => true,
            'data' => [
                'status' => 'ongoing',
                'reference' => 'relata_sub_pending_cb',
                'amount' => 6000,
                'currency' => 'GHS',
            ],
        ], 200),
    ]);

    $this->actingAs($owner)
        ->get(route('billing.callback', ['reference' => 'relata_sub_pending_cb']))
        ->assertRedirect(route('billing.pending', ['reference' => 'relata_sub_pending_cb']));

    expect(Subscription::query()->where('tenant_id', $shop->id)->value('status'))
        ->toBe(SubscriptionStatus::Pending->value);
});

test('retry checkout creates a new pending attempt without duplicating the company', function (): void {
    ['shop' => $shop, 'owner' => $owner] = ownerWithPendingShop();

    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::sequence()
            ->push([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/one',
                    'access_code' => 'a1',
                    'reference' => 'r1',
                ],
            ])
            ->push([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/two',
                    'access_code' => 'a2',
                    'reference' => 'r2',
                ],
            ]),
    ]);

    $this->actingAs($owner)->post(route('billing.checkout'), ['plan_code' => 'starter']);
    $this->actingAs($owner)->post(route('billing.checkout'), ['plan_code' => 'starter']);

    expect(SubscriptionCheckout::query()->where('tenant_id', $shop->id)->count())->toBe(2)
        ->and(Company::query()->whereKey($shop->id)->count())->toBe(1)
        ->and(Subscription::query()->where('tenant_id', $shop->id)->count())->toBe(1);
});
