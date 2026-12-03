<?php

use App\Enums\PaymentMethod;
use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Models\User;
use App\Notifications\OrderEventNotification;
use App\Notifications\OrderPaymentConfirmedNotification;
use App\Notifications\SubscriptionActivatedNotification;
use App\Services\Billing\SubscriptionActivationService;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'services.paystack.secret_key' => 'sk_test_relata',
        'relata.plans.starter.price_ghs' => 60,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

test('verified subscription activation sends one owner email and ignores retries', function (): void {
    Notification::fake();

    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    $shop = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    Subscription::factory()->pending()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);
    $checkout = SubscriptionCheckout::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'initiated_by_user_id' => $owner->id,
        'reference' => 'relata_sub_mail_1',
        'amount' => 60,
        'currency' => 'GHS',
        'status' => 'pending',
        'metadata' => ['tenant_id' => $shop->id, 'plan_id' => $plan->id],
    ]);

    $verified = [
        'status' => 'success',
        'reference' => 'relata_sub_mail_1',
        'amount' => 6000,
        'currency' => 'GHS',
        'metadata' => ['tenant_id' => $shop->id, 'plan_id' => $plan->id],
        'customer' => ['customer_code' => 'CUS_mail'],
    ];

    $activation = app(SubscriptionActivationService::class);
    $activation->activateFromVerifiedCheckout($checkout, $verified);
    $activation->activateFromVerifiedCheckout($checkout->fresh(), $verified);

    Notification::assertSentToTimes($owner, SubscriptionActivatedNotification::class, 1);
    expect($checkout->fresh()->confirmation_email_sent_at)->not->toBeNull()
        ->and(Subscription::query()->where('tenant_id', $shop->id)->value('status'))
        ->toBe(SubscriptionStatus::Active->value);
});

test('staff recorded payment sends no staff email; claim alone does not', function (): void {
    Notification::fake();

    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    $shop = Company::factory()->create([
        'slug' => 'mail-shop',
        'setup_completed' => true,
        'settings' => ['momo_number' => '0240001111'],
    ]);
    $branch = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    Subscription::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
    ]);
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'email' => 'buyer@example.com',
    ]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'tracking_token' => 'track-mail-1',
    ]);

    $this->from(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => $order->tracking_token]), [
            'amount' => 50,
            'method' => PaymentMethod::MobileMoney->value,
            'reference' => 'MOMO-CLAIM-1',
        ])
        ->assertRedirect();

    $claim = OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->first();
    expect($claim)->not->toBeNull()
        ->and($claim->confirmation_email_sent_at)->toBeNull();
    Notification::assertSentTimes(OrderPaymentConfirmedNotification::class, 0);

    $this->actingAs($owner)
        ->post(route('payments.confirm', $claim))
        ->assertRedirect();

    // Starter: no "order payment confirmed" email to owner, assistant,
    // cashier or customer — staff get an in-app notification instead.
    Notification::assertSentTimes(OrderPaymentConfirmedNotification::class, 0);
    Notification::assertNotSentTo($owner, OrderPaymentConfirmedNotification::class);
    Notification::assertSentTo($owner, OrderEventNotification::class);
    expect($claim->fresh()->confirmation_email_sent_at)->not->toBeNull();

    Notification::fake();

    $this->actingAs($owner)
        ->post(route('payments.confirm', $claim->fresh()))
        ->assertRedirect();

    Notification::assertNothingSent();
});

test('growth shop with email opt-in emails the customer once on payment confirm', function (): void {
    Notification::fake();
    config(['mail.default' => 'smtp']);

    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    $shop = Company::factory()->create([
        'slug' => 'mail-growth-shop',
        'setup_completed' => true,
        'settings' => [
            'momo_number' => '0240001111',
            'email_notifications_enabled' => true,
        ],
    ]);
    $branch = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'email' => 'buyer@example.com',
    ]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'tracking_token' => 'track-mail-growth',
    ]);

    $this->actingAs($owner)
        ->post(route('payments.record.store', $order), [
            'amount' => 50,
            'method' => PaymentMethod::MobileMoney->value,
            'reference' => 'MOMO-GROWTH-1',
        ])
        ->assertRedirect();

    $payment = OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->firstOrFail();

    // Customer gets the payment-confirmed email; staff get none.
    Notification::assertSentOnDemand(OrderPaymentConfirmedNotification::class, function (OrderPaymentConfirmedNotification $notification) use ($payment): bool {
        return $notification->audience === 'customer'
            && $notification->payment->id === $payment->id;
    });
    Notification::assertSentTimes(OrderPaymentConfirmedNotification::class, 1);
    Notification::assertNotSentTo($owner, OrderPaymentConfirmedNotification::class);
    Notification::assertSentTo($owner, OrderEventNotification::class);

    // Dedupe: recording path already consumed the one send.
    Notification::fake();

    $this->actingAs($owner)
        ->post(route('payments.confirm', $payment->fresh()))
        ->assertRedirect();

    Notification::assertSentTimes(OrderPaymentConfirmedNotification::class, 0);
});
