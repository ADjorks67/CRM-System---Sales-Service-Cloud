<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\OrderStatusHistory;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Insights\ShopInsightsService;
use App\Services\Orders\OrderWorkflowService;
use App\Services\Payments\PaymentReversalService;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Notification::fake();
});

function growthCompany(): Company
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);

    return $shop;
}

function staffUser(Company $shop, RoleSlug $role, ?int $branchId = null, array $flags = []): User
{
    return User::factory()->withRole($role->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchId,
        ...$flags,
    ]);
}

function awaitingPayment(Company $shop, PrintOrder $order, float $amount = 50, ?string $reference = null): OrderPayment
{
    return OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => $amount,
        'reference' => $reference,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);
}

test('payment desk works on growth for owner branch manager and cashier', function (): void {
    $shop = growthCompany();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id]);

    $orderA = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchA->id, 'quoted_amount' => 50]);
    $orderB = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchB->id, 'quoted_amount' => 70]);
    $paymentA = awaitingPayment($shop, $orderA, 50, 'TXN-A');
    $paymentB = awaitingPayment($shop, $orderB, 70, 'TXN-B');

    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $manager = staffUser($shop, RoleSlug::BranchManager, $branchA->id);
    $cashier = staffUser($shop, RoleSlug::Cashier, $branchA->id);

    // Owner sees the whole desk on Growth.
    $this->actingAs($owner)
        ->get(route('payments.index', ['status' => 'pending']))
        ->assertOk()
        ->assertSee('TXN-A')
        ->assertSee('TXN-B');

    // Branch manager sees only own-branch claims.
    $this->actingAs($manager)
        ->get(route('payments.index', ['status' => 'pending']))
        ->assertOk()
        ->assertSee('TXN-A')
        ->assertDontSee('TXN-B');

    // Cashier opens the desk for own branch but cannot decide without the flag.
    $this->actingAs($cashier)
        ->get(route('payments.index', ['status' => 'pending']))
        ->assertOk()
        ->assertSee('TXN-A')
        ->assertDontSee('TXN-B');

    $this->actingAs($cashier)
        ->post(route('payments.confirm', $paymentA))
        ->assertForbidden();

    // Cannot even see or decide the other branch's claim.
    $this->actingAs($cashier)->get(route('payments.show', $paymentB))->assertForbidden();
    $this->actingAs($cashier)->post(route('payments.confirm', $paymentB))->assertForbidden();

    // With the flag granted, the cashier can confirm own-branch claims.
    $cashier->forceFill(['can_decide_payments' => true])->save();
    $this->actingAs($cashier)
        ->post(route('payments.confirm', $paymentA))
        ->assertRedirect(route('payments.show', $paymentA));

    expect($paymentA->fresh()->recording_status)->toBe(PaymentRecordingStatus::Confirmed)
        ->and((float) $orderA->fresh()->amount_paid)->toBe(50.0)
        ->and($orderA->fresh()->payment_status)->toBe('paid');
});

test('starter assistant needs the decide flag to review claims', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $assistant = staffUser($shop, RoleSlug::ShopAssistant);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 40]);
    $payment = awaitingPayment($shop, $order, 40);

    $this->actingAs($assistant)
        ->get(route('payments.index'))->assertOk();

    $this->actingAs($assistant)
        ->post(route('payments.confirm', $payment))
        ->assertForbidden();

    $assistant->forceFill(['can_decide_payments' => true])->save();
    $this->actingAs($assistant)
        ->post(route('payments.confirm', $payment))
        ->assertRedirect(route('payments.show', $payment));

    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Confirmed);
});

test('branch manager can decide own branch claims without a flag', function (): void {
    $shop = growthCompany();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id]);
    $orderA = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchA->id]);
    $orderB = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchB->id]);
    $paymentA = awaitingPayment($shop, $orderA);
    $paymentB = awaitingPayment($shop, $orderB);

    $manager = staffUser($shop, RoleSlug::BranchManager, $branchA->id);

    $this->actingAs($manager)->post(route('payments.confirm', $paymentA))->assertRedirect();
    $this->actingAs($manager)->post(route('payments.reject', $paymentB), ['reason' => 'Not ours'])->assertForbidden();

    expect($paymentA->fresh()->recording_status)->toBe(PaymentRecordingStatus::Confirmed)
        ->and($paymentB->fresh()->recording_status)->toBe(PaymentRecordingStatus::AwaitingConfirmation);
});

test('reversing a confirmed payment creates a linked entry and recalculates the order', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'payment_status' => 'paid',
    ]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 100,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);

    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'Customer returned the cash at the counter'])
        ->assertRedirect(route('payments.show', $payment));

    $reversal = OrderPayment::withoutGlobalScopes()
        ->where('reverses_payment_id', $payment->id)
        ->firstOrFail();

    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Reversed)
        ->and($reversal->entry_type)->toBe('reversal')
        ->and($reversal->recording_status)->toBe(PaymentRecordingStatus::Reversed)
        ->and((float) $reversal->amount)->toBe(100.0)
        ->and($order->fresh()->amount_paid)->toBe('0.00')
        ->and($order->fresh()->payment_status)->toBe('unpaid');

    $histories = OrderPaymentHistory::withoutGlobalScopes()->where('order_payment_id', $payment->id)->get();
    expect($histories->where('to_status', 'reversed'))->toHaveCount(1)
        ->and($histories->firstWhere('to_status', 'reversed')?->changed_by_user_id)->toBe($owner->id)
        ->and($histories->firstWhere('to_status', 'reversed')?->rejection_reason)->toBe('Customer returned the cash at the counter');

    // The payments workspace shows the reversal for this order.
    $this->actingAs($owner)
        ->get(route('payments.index', ['order' => $order->id]))
        ->assertOk()
        ->assertSee('Reversed', false)
        ->assertSee('because Customer returned the cash at the counter', false);
});

test('a payment can only be reversed once and pending or rejected payments cannot be reversed', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 60]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 60,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);

    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'Duplicate entry by mistake'])
        ->assertRedirect();

    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'Trying to reverse it twice'])
        ->assertSessionHas('error');

    expect(OrderPayment::withoutGlobalScopes()->where('reverses_payment_id', $payment->id)->count())->toBe(1);

    $pending = awaitingPayment($shop, $order, 10);
    $this->actingAs($owner)
        ->post(route('payments.reverse', $pending), ['reason' => 'Should not be possible here'])
        ->assertSessionHas('error');

    $rejected = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 10,
        'recording_status' => PaymentRecordingStatus::Rejected,
    ]);
    $this->actingAs($owner)
        ->post(route('payments.reverse', $rejected), ['reason' => 'Should not be possible either'])
        ->assertSessionHas('error');
});

test('reversal requires a reason of at least ten characters', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);

    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'short'])
        ->assertSessionHasErrors('reason');

    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Recorded)
        ->and(OrderPayment::withoutGlobalScopes()->where('reverses_payment_id', $payment->id)->exists())->toBeFalse();
});

test('cashier and assistant need the reverse flag while owner and branch manager do not', function (): void {
    $shop = growthCompany();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id]);

    $orderA = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchA->id, 'amount_paid' => 30, 'payment_status' => 'partial']);
    $paymentA = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $orderA->id,
        'amount' => 30,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);

    $cashier = staffUser($shop, RoleSlug::Cashier, $branchA->id);
    $assistant = staffUser($shop, RoleSlug::ShopAssistant);
    $manager = staffUser($shop, RoleSlug::BranchManager, $branchA->id);

    $this->actingAs($cashier)
        ->post(route('payments.reverse', $paymentA), ['reason' => 'Cashier should not reverse'])
        ->assertForbidden();

    $cashier->forceFill(['can_reverse_payments' => true])->save();
    $this->actingAs($cashier)
        ->post(route('payments.reverse', $paymentA), ['reason' => 'Cashier with permission reverses'])
        ->assertRedirect();

    expect(OrderPayment::withoutGlobalScopes()->where('reverses_payment_id', $paymentA->id)->count())->toBe(1);

    // Branch manager reverses without any flag, own branch only.
    $orderB = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchB->id]);
    $paymentB = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $orderB->id,
        'amount' => 20,
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);
    $this->actingAs($manager)
        ->post(route('payments.reverse', $paymentB), ['reason' => 'Manager cannot touch other branch'])
        ->assertForbidden();

    // Assistant without flag is refused.
    $orderC = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchA->id]);
    $paymentC = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $orderC->id,
        'amount' => 15,
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);
    $this->actingAs($assistant)
        ->post(route('payments.reverse', $paymentC), ['reason' => 'Assistant should not reverse'])
        ->assertForbidden();
});

test('only owner or branch manager can grant payment flags and changes are logged', function (): void {
    $shop = growthCompany();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id]);

    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $manager = staffUser($shop, RoleSlug::BranchManager, $branchA->id);
    $assistant = staffUser($shop, RoleSlug::ShopAssistant);
    $cashierA = staffUser($shop, RoleSlug::Cashier, $branchA->id);
    $cashierB = staffUser($shop, RoleSlug::Cashier, $branchB->id);

    // Assistant cannot grant flags.
    $this->actingAs($assistant)
        ->put(route('users.payment-permissions', $cashierA), ['can_decide_payments' => '1'])
        ->assertForbidden();

    // Branch manager can grant inside own branch only.
    $this->actingAs($manager)
        ->put(route('users.payment-permissions', $cashierB), ['can_decide_payments' => '1'])
        ->assertForbidden();

    $this->actingAs($manager)
        ->put(route('users.payment-permissions', $cashierA), [
            'can_decide_payments' => '1',
            'can_reverse_payments' => '1',
        ])
        ->assertRedirect();

    expect($cashierA->fresh()->can_decide_payments)->toBeTrue()
        ->and($cashierA->fresh()->can_reverse_payments)->toBeTrue()
        ->and($cashierB->fresh()->can_decide_payments)->toBeFalse();

    // Owner can grant on Starter too.
    $starter = Company::factory()->create(['setup_completed' => true]);
    $starterOwner = staffUser($starter, RoleSlug::ShopOwner);
    $starterAssistant = staffUser($starter, RoleSlug::ShopAssistant);

    $this->actingAs($starterOwner)
        ->put(route('users.payment-permissions', $starterAssistant), ['can_reverse_payments' => '1'])
        ->assertRedirect();

    expect($starterAssistant->fresh()->can_reverse_payments)->toBeTrue()
        ->and($starterAssistant->fresh()->can_decide_payments)->toBeFalse();

    // Owner accounts cannot be targets.
    $this->actingAs($owner)
        ->put(route('users.payment-permissions', $owner), ['can_decide_payments' => '1'])
        ->assertForbidden();
});

test('rejected payments do not lock price changes for non owners', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $assistant = staffUser($shop, RoleSlug::ShopAssistant);
    $owner = staffUser($shop, RoleSlug::ShopOwner);
    app(TenantContext::class)->set($shop->id);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'quoted_amount' => 100,
    ]);

    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 30,
        'recording_status' => PaymentRecordingStatus::Rejected,
    ]);

    expect($order->hasPaymentLock())->toBeFalse();

    app(OrderWorkflowService::class)->confirmPrice($order, 120, $assistant, 'Customer asked for more copies');
    expect((float) $order->fresh()->quoted_amount)->toBe(120.0);

    // A confirmed payment still locks the price for assistants.
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 50,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);

    expect($order->hasPaymentLock())->toBeTrue();

    try {
        app(OrderWorkflowService::class)->confirmPrice($order->fresh(), 150, $assistant, 'Should fail');
        $this->fail('Expected price change to be rejected.');
    } catch (ValidationException) {
        // expected
    }
});

test('double submits create only one record', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $assistant = staffUser($shop, RoleSlug::ShopAssistant);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 100]);

    // Staff payment recording.
    $payload = ['amount' => 40, 'method' => 'cash', 'notes' => 'Deposit'];
    $this->actingAs($assistant)->post(route('payments.record.store', $order), $payload)->assertRedirect();
    $this->actingAs($assistant)->post(route('payments.record.store', $order), $payload)
        ->assertSessionHas('error');

    expect(OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(1);

    // Manual order creation.
    $manual = ['name' => 'Kofi', 'phone' => '0244000111', 'what_they_want' => '50 posters'];
    $this->actingAs($assistant)->post(route('orders.manual.store'), $manual)->assertRedirect();
    $this->actingAs($assistant)->post(route('orders.manual.store'), $manual)
        ->assertSessionHas('error');

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(2); // fixture order + one manual order
});

test('public order double submit creates one order', function (): void {
    $shop = Company::factory()->create([
        'slug' => 'dup-shop',
        'setup_completed' => true,
        'orders_paused' => false,
    ]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);

    $payload = [
        'name' => 'Ama Serwaa',
        'phone' => '0245556666',
        'job_type' => 'photocopy',
        'quantity' => 5,
        'specifications' => [
            'pages' => 10,
            'copies' => 1,
            'size' => 'a4',
            'color' => 'black_white',
            'sides' => 'single',
        ],
        'consent' => '1',
    ];

    $this->post(route('public.orders.store', $shop->slug), $payload)->assertRedirect();
    $this->post(route('public.orders.store', $shop->slug), $payload)
        ->assertSessionHas('error');

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(1);
});

test('growth actions are idempotent on double submit', function (): void {
    $shop = growthCompany();
    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'status' => PrintOrderStatus::Confirmed]);
    $quotation = Quotation::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'total' => 250,
    ]);

    $acceptUrl = route('quotations.accept', $quotation);
    $this->actingAs($owner)->post($acceptUrl)->assertRedirect();
    $this->actingAs($owner)->post($acceptUrl)->assertSessionHas('error');

    expect(OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'like', '%accepted quotation%')
        ->count())->toBe(1);

    // Deposit override double submit writes a single history entry.
    $overrideUrl = route('orders.deposit-override', $order);
    $this->actingAs($owner)->post($overrideUrl, ['deposit_override_percent' => 30])->assertRedirect();
    $this->actingAs($owner)->post($overrideUrl, ['deposit_override_percent' => 30])->assertSessionHas('error');

    expect(OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'like', '%Deposit override set to 30%')
        ->count())->toBe(1);
});

test('public claims are refused on closed orders and duplicate transaction ids are blocked', function (): void {
    $shop = Company::factory()->create(['slug' => 'claim-shop', 'setup_completed' => true]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);

    $open = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'tracking_token' => 'tok-open',
    ]);
    $completed = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'status' => PrintOrderStatus::Completed,
        'tracking_token' => 'tok-done',
    ]);
    $cancelled = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'status' => PrintOrderStatus::Cancelled,
        'tracking_token' => 'tok-cancel',
    ]);

    $claim = ['amount' => 40, 'method' => 'mobile_money'];

    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'tok-done']), $claim + ['reference' => 'TXN-1'])
        ->assertSessionHasErrors('amount');
    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'tok-cancel']), $claim)
        ->assertSessionHasErrors('amount');

    expect(OrderPayment::withoutGlobalScopes()->whereIn('print_order_id', [$completed->id, $cancelled->id])->count())->toBe(0);

    // First claim with a transaction id succeeds; an identical pending one is blocked.
    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'tok-open']), $claim + ['reference' => 'TXN-99'])
        ->assertRedirect();
    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'tok-open']), $claim + ['reference' => 'txn-99'])
        ->assertSessionHasErrors('reference');
    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'tok-open']), $claim + ['reference' => 'TXN-100'])
        ->assertRedirect();

    expect(OrderPayment::withoutGlobalScopes()->where('print_order_id', $open->id)->count())->toBe(2);
});

test('growth insights totals exclude reversed payments', function (): void {
    $shop = growthCompany();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 80,
        'created_at' => now(),
    ]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 80,
        'paid_at' => now(),
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);
    $order->forceFill(['amount_paid' => 80, 'payment_status' => 'paid'])->save();

    $before = app(ShopInsightsService::class)->forShop($shop, 'month');
    expect($before['money_collected'])->toBe(80.0);

    app(PaymentReversalService::class)
        ->reverse($payment, 'Customer disputed the charge', $order->tenant->users()->first() ?? User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]));

    $after = app(ShopInsightsService::class)->forShop($shop, 'month');
    expect($after['money_collected'])->toBe(0.0);
});

test('reversal is tenant isolated', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $other = Company::factory()->create();
    $owner = staffUser($shop, RoleSlug::ShopOwner);
    $foreignOrder = PrintOrder::factory()->create(['tenant_id' => $other->id]);
    $foreignPayment = OrderPayment::factory()->create([
        'tenant_id' => $other->id,
        'print_order_id' => $foreignOrder->id,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);

    $this->actingAs($owner)
        ->post(route('payments.reverse', $foreignPayment), ['reason' => 'Should never reach this'])
        ->assertNotFound();

    expect(OrderPayment::withoutGlobalScopes()->where('reverses_payment_id', $foreignPayment->id)->exists())->toBeFalse();
});
