<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    app(PlanCatalog::class)->syncFromConfig();
});

function starterTenant(array $settings = []): Company
{
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'slug' => 'starter-shop',
        'settings' => array_merge([
            'payment_methods' => [
                'cash' => true,
                'mobile_money' => true,
                'bank_transfer' => true,
                'paystack_link' => true,
            ],
            'momo_network' => 'MTN',
            'momo_number' => '0240000000',
            'momo_account_name' => 'Ama Shop',
            'bank_details' => 'GCB Bank - 1234567890 - Ama Shop',
            'paystack_payment_link' => 'https://pay.example.com/shop',
            'paystack_payment_label' => 'Pay with Paystack',
        ], $settings),
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    return $shop;
}

function growthTenant(array $settings = []): Company
{
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'slug' => 'growth-shop',
        'settings' => array_merge([
            'payment_methods' => [
                'cash' => true,
                'mobile_money' => true,
                'bank_transfer' => true,
                'paystack_link' => true,
            ],
            'momo_network' => 'MTN',
            'momo_number' => '0240000000',
            'momo_account_name' => 'Ama Shop',
            'bank_details' => 'GCB Bank - 1234567890 - Ama Shop',
            'paystack_payment_link' => 'https://pay.example.com/shop',
            'paystack_payment_label' => 'Pay with Paystack',
        ], $settings),
    ]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    return $shop;
}

function tenantOwner(Company $shop): User
{
    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
}

test('starter settings page hides bank and payment link fields', function (): void {
    $shop = starterTenant();

    $this->actingAs(tenantOwner($shop))
        ->get(route('shop.settings.edit'))
        ->assertOk()
        ->assertSee('MoMo network')
        ->assertSee('MoMo number')
        ->assertSee('MoMo account name')
        ->assertSee('accept_cash')
        ->assertSee('accept_momo')
        ->assertDontSee('Bank transfer')
        ->assertDontSee('External Paystack')
        ->assertDontSee('bank_details')
        ->assertDontSee('Your Paystack / payment link')
        ->assertDontSee('Payment link button label')
        ->assertDontSee('Paystack');
});

test('growth settings page still shows bank and payment link fields', function (): void {
    $shop = growthTenant();

    $this->actingAs(tenantOwner($shop))
        ->get(route('shop.settings.edit'))
        ->assertOk()
        ->assertSee('Bank transfer')
        ->assertSee('External Paystack / payment link')
        ->assertSee('bank_details')
        ->assertSee('Your Paystack / payment link')
        ->assertSee('Payment link button label');
});

test('starter settings save ignores posted bank and link values', function (): void {
    $shop = starterTenant(['bank_details' => 'Existing bank details', 'paystack_payment_link' => 'https://old.example.com']);
    $owner = tenantOwner($shop);

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), [
            'name' => $shop->name,
            'accept_cash' => '1',
            'accept_momo' => '1',
            'accept_bank' => '1',
            'accept_paystack_link' => '1',
            'momo_number' => '0241111111',
            'bank_details' => 'Hacked bank details',
            'paystack_payment_link' => 'https://evil.example.com',
            'paystack_payment_label' => 'Evil label',
        ])
        ->assertRedirect();

    $settings = $shop->fresh()->settings;
    expect($settings['momo_number'])->toBe('0241111111')
        ->and($settings['bank_details'])->toBe('Existing bank details')
        ->and($settings['paystack_payment_link'])->toBe('https://old.example.com')
        ->and($settings['payment_methods']['bank_transfer'])->toBeTrue()
        ->and($settings['payment_methods']['paystack_link'])->toBeTrue();
});

test('growth settings save still persists bank and link values', function (): void {
    $shop = growthTenant();
    $owner = tenantOwner($shop);

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), [
            'name' => $shop->name,
            'accept_bank' => '1',
            'accept_paystack_link' => '1',
            'bank_details' => 'GCB Bank - 999',
            'paystack_payment_link' => 'https://pay.example.com/new',
            'paystack_payment_label' => 'Pay now',
        ])
        ->assertRedirect();

    $settings = $shop->fresh()->settings;
    expect($settings['bank_details'])->toBe('GCB Bank - 999')
        ->and($settings['paystack_payment_link'])->toBe('https://pay.example.com/new')
        ->and($settings['paystack_payment_label'])->toBe('Pay now')
        ->and($settings['payment_methods']['bank_transfer'])->toBeTrue()
        ->and($settings['payment_methods']['paystack_link'])->toBeTrue();
});

test('starter staff cannot record bank transfer or other payments', function (): void {
    $shop = starterTenant();
    $owner = tenantOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    foreach (['bank_transfer', 'other'] as $method) {
        $this->actingAs($owner)
            ->post(route('payments.record.store', $order), [
                'amount' => 40,
                'method' => $method,
            ])
            ->assertSessionHasErrors('method');
    }

    expect(OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(0);

    $this->actingAs($owner)
        ->post(route('payments.record.store', $order), [
            'amount' => 40,
            'method' => 'mobile_money',
        ])
        ->assertRedirect();

    expect(OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(1);
});

test('growth staff can still record bank transfer payments', function (): void {
    $shop = growthTenant();
    $owner = tenantOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    $this->actingAs($owner)
        ->post(route('payments.record.store', $order), [
            'amount' => 40,
            'method' => 'bank_transfer',
        ])
        ->assertRedirect();

    expect(OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('method', PaymentMethod::BankTransfer)
        ->exists())->toBeTrue();
});

test('starter record payment form only offers cash and mobile money', function (): void {
    $shop = starterTenant();
    $owner = tenantOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    $this->actingAs($owner)
        ->get(route('payments.record.order', $order))
        ->assertOk()
        ->assertSee('Mobile Money')
        ->assertSee('Cash')
        ->assertDontSee('Bank transfer')
        ->assertDontSee('>Other<');
});

test('starter tracking page shows only momo and cash payment options', function (): void {
    $shop = starterTenant();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'tracking_token' => 'starter-track-token',
        'status' => PrintOrderStatus::Confirmed,
    ]);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 'starter-track-token']))
        ->assertOk()
        ->assertSee('0240000000')
        ->assertSee('Cash is accepted at pickup.')
        ->assertDontSee('GCB Bank')
        ->assertDontSee('pay.example.com')
        ->assertDontSee('Pay with Paystack')
        ->assertDontSee('Bank transfer')
        ->assertDontSee('>Other<');
});

test('starter customer cannot claim payment with bank transfer or other', function (): void {
    $shop = starterTenant();
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'tracking_token' => 'claim-token',
        'status' => PrintOrderStatus::Confirmed,
    ]);

    foreach (['bank_transfer', 'other'] as $method) {
        $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'claim-token']), [
            'amount' => 40,
            'method' => $method,
        ])->assertSessionHasErrors('method');
    }

    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'claim-token']), [
        'amount' => 40,
        'method' => 'mobile_money',
        'reference' => 'MM-1',
    ])->assertSessionHas('success');

    expect(OrderPayment::withoutGlobalScopes()->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation)->count())->toBe(1);
});

test('starter tracking page still shows method of existing bank transfer record', function (): void {
    $shop = starterTenant();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 40,
        'payment_status' => 'partial',
        'tracking_token' => 'legacy-token',
        'status' => PrintOrderStatus::Confirmed,
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 40,
        'method' => PaymentMethod::BankTransfer,
        'recording_status' => PaymentRecordingStatus::Confirmed,
        'paid_at' => now(),
    ]);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 'legacy-token']))
        ->assertOk()
        ->assertSee('Bank transfer')
        ->assertDontSee('GCB Bank')
        ->assertDontSee('pay.example.com');
});

test('starter insights only list cash and mobile money payment rows', function (): void {
    $shop = starterTenant();
    $owner = tenantOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    foreach ([PaymentMethod::Cash, PaymentMethod::MobileMoney, PaymentMethod::BankTransfer, PaymentMethod::Other] as $method) {
        OrderPayment::factory()->create([
            'tenant_id' => $shop->id,
            'print_order_id' => $order->id,
            'amount' => 10,
            'method' => $method,
            'recording_status' => PaymentRecordingStatus::Confirmed,
            'paid_at' => now(),
        ]);
    }

    $this->actingAs($owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertSee('Cash')
        ->assertSee('Mobile Money')
        ->assertDontSee('Bank transfer')
        ->assertDontSee('>Other<');
});

test('growth insights still list every payment method row', function (): void {
    $shop = growthTenant();
    $owner = tenantOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    foreach ([PaymentMethod::Cash, PaymentMethod::BankTransfer] as $method) {
        OrderPayment::factory()->create([
            'tenant_id' => $shop->id,
            'print_order_id' => $order->id,
            'amount' => 10,
            'method' => $method,
            'recording_status' => PaymentRecordingStatus::Confirmed,
            'paid_at' => now(),
        ]);
    }

    $this->actingAs($owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertSee('Cash')
        ->assertSee('Bank transfer');
});

test('growth tracking page still shows bank details and payment link', function (): void {
    $shop = growthTenant();
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'tracking_token' => 'growth-track-token',
        'status' => PrintOrderStatus::Confirmed,
    ]);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 'growth-track-token']))
        ->assertOk()
        ->assertSee('GCB Bank')
        ->assertSee('pay.example.com')
        ->assertSee('Pay with Paystack')
        ->assertSee('Bank transfer');
});
