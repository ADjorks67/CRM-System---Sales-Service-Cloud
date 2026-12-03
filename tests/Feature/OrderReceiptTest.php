<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderReceipt;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Notification::fake();
});

function receiptShop(bool $growth = false): Company
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    if ($growth) {
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        Subscription::factory()->active()->create([
            'tenant_id' => $shop->id,
            'plan_id' => $plan->id,
        ]);
    }

    return $shop;
}

function receiptStaff(Company $shop, RoleSlug $role, array $flags = []): User
{
    return User::factory()->withRole($role->value)->create([
        'company_id' => $shop->id,
        ...$flags,
    ]);
}

function receiptOrder(Company $shop, float $quoted = 100): PrintOrder
{
    return PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => $quoted,
        'amount_paid' => 0,
        'payment_status' => 'unpaid',
    ]);
}

function payOrder(TestCase $test, Company $shop, User $staff, PrintOrder $order, float $amount, string $method = 'cash', array $extra = []): void
{
    $test->actingAs($staff)
        ->post(route('payments.record.store', $order), [
            'amount' => $amount,
            'method' => $method,
            'reference' => 'RCPT-'.$amount,
            ...$extra,
        ])
        ->assertRedirect();
}

test('partial payment shows progress and no receipt on the tracking page', function (): void {
    $shop = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $order = receiptOrder($shop, 100);

    payOrder($this, $shop, $owner, $order, 40);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Payment received')
        ->assertSee('Partially paid')
        ->assertSee('GH₵ 40.00')
        ->assertDontSee('No further payment is required')
        ->assertDontSee('View receipt');

    expect(OrderReceipt::withoutGlobalScopes()->count())->toBe(0);

    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertNotFound();
});

test('the final staff payment issues one sequential receipt per shop', function (): void {
    $shop = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $orderA = receiptOrder($shop, 100);
    $orderB = receiptOrder($shop, 50);

    payOrder($this, $shop, $owner, $orderA, 60);
    expect(OrderReceipt::withoutGlobalScopes()->count())->toBe(0);

    payOrder($this, $shop, $owner, $orderA, 40);
    payOrder($this, $shop, $owner, $orderB, 50);

    $receipts = OrderReceipt::withoutGlobalScopes()->orderBy('id')->get();
    expect($receipts)->toHaveCount(2)
        ->and($receipts[0]->receipt_number)->toBe('RC-0001')
        ->and($receipts[1]->receipt_number)->toBe('RC-0002')
        ->and($receipts[0]->print_order_id)->toBe($orderA->id)
        ->and($receipts[1]->print_order_id)->toBe($orderB->id);

    // Staff receipt page shows the document.
    $this->actingAs($owner)
        ->get(route('orders.receipts.show', $orderA))
        ->assertOk()
        ->assertSee('Paid in full')
        ->assertSee('RC-0001')
        ->assertSee('Payment history')
        ->assertSee('GH₵ 60.00')
        ->assertSee('GH₵ 40.00');
});

test('confirming a customer claim that completes payment issues a receipt', function (): void {
    $shop = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $order = receiptOrder($shop, 80);

    payOrder($this, $shop, $owner, $order, 30);

    // Customer claims the remaining balance.
    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => $order->tracking_token]), [
        'amount' => 50,
        'method' => 'mobile_money',
        'reference' => 'MM-TXN-1',
    ])->assertRedirect();

    // Pending claim does not count: still no receipt.
    expect(OrderReceipt::withoutGlobalScopes()->count())->toBe(0);

    $claim = OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation)
        ->firstOrFail();

    $this->actingAs($owner)
        ->post(route('payments.confirm', $claim))
        ->assertRedirect();

    $receipt = OrderReceipt::withoutGlobalScopes()->sole();
    expect($receipt->receipt_number)->toBe('RC-0001')
        ->and($receipt->print_order_id)->toBe($order->id);
});

test('the receipt lists confirmed payments and excludes pending claims', function (): void {
    $shop = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $order = receiptOrder($shop, 50);

    // Overpay slightly so a still-pending claim can coexist with a receipt.
    payOrder($this, $shop, $owner, $order, 60, extra: ['overpayment_reason' => 'Customer rounded up the cash']);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 20,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $receipt = OrderReceipt::withoutGlobalScopes()->sole();

    $this->actingAs($owner)
        ->get(route('orders.receipts.show', $order))
        ->assertOk()
        ->assertSee('GH₵ 60.00')
        ->assertDontSee('GH₵ 20.00');

    // Fully paid tracking page hides the claim form and shows the receipt.
    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Payment completed. No further payment is required.')
        ->assertSee('View receipt')
        ->assertDontSee('Submit payment claim');
});

test('reversing a payment voids the receipt and repaying issues a linked receipt', function (): void {
    $shop = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner, ['can_reverse_payments' => true]);
    $order = receiptOrder($shop, 100);

    payOrder($this, $shop, $owner, $order, 100);
    $first = OrderReceipt::withoutGlobalScopes()->sole();
    expect($first->status)->toBe('issued');

    $payment = OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('entry_type', 'payment')
        ->sole();

    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'Customer returned the cash payment'])
        ->assertRedirect();

    $first->refresh();
    expect($first->status)->toBe('void')
        ->and($first->void_reason)->toBe('Customer returned the cash payment')
        ->and($first->voided_at)->not->toBeNull();

    // The void receipt is still viewable and marked void.
    $this->actingAs($owner)
        ->get(route('orders.receipts.show', $order))
        ->assertOk()
        ->assertSee('Voided')
        ->assertSee('VOID');

    // Repay in full: a new receipt linked to the voided one.
    payOrder($this, $shop, $owner, $order, 60);
    payOrder($this, $shop, $owner, $order, 40);

    $receipts = OrderReceipt::withoutGlobalScopes()->orderBy('id')->get();
    expect($receipts)->toHaveCount(2)
        ->and($receipts[1]->receipt_number)->not->toBe($first->receipt_number)
        ->and($receipts[1]->status)->toBe('issued')
        ->and($receipts[1]->supersedes_receipt_id)->toBe($first->id);
});

test('backfill issues receipts for already paid orders and is idempotent', function (): void {
    $shop = receiptShop();
    $order = receiptOrder($shop, 100);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 100,
        'recording_status' => PaymentRecordingStatus::Confirmed,
        'paid_at' => now()->subDays(3),
    ]);
    $order->forceFill(['amount_paid' => 100, 'payment_status' => 'paid'])->save();

    $this->artisan('relata:backfill-receipts')->assertSuccessful();
    $this->artisan('relata:backfill-receipts')->assertSuccessful();

    $receipts = OrderReceipt::withoutGlobalScopes()->get();
    expect($receipts)->toHaveCount(1)
        ->and($receipts->first()->receipt_number)->toBe('RC-0001')
        ->and($receipts->first()->print_order_id)->toBe($order->id);
});

test('receipt access is bound to the tracking token and tenant', function (): void {
    $shop = receiptShop();
    $other = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $outsider = receiptStaff($other, RoleSlug::ShopOwner);
    $order = receiptOrder($shop, 100);
    payOrder($this, $shop, $owner, $order, 100);

    // Wrong token and wrong shop slug both 404.
    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => 'wrong-token']))
        ->assertNotFound();
    $this->get(route('public.orders.receipts.show', ['shop' => $other->slug, 'token' => $order->tracking_token]))
        ->assertNotFound();

    // Another tenant's staff cannot even resolve the order (tenant-scoped binding).
    $this->actingAs($outsider)
        ->get(route('orders.receipts.show', $order))
        ->assertNotFound();

    // Guest cannot open the staff route.
    auth()->logout();
    $this->get(route('orders.receipts.show', $order))->assertRedirect();
});

test('the receipt page shows the QR target and the pdf renders', function (): void {
    $shop = receiptShop();
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $order = receiptOrder($shop, 100);
    payOrder($this, $shop, $owner, $order, 100);

    $trackUrl = route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]);

    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Paid in full')
        ->assertSee($trackUrl, false);

    $response = $this->actingAs($owner)->get(route('orders.receipts.pdf', $order));
    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});

test('receipts work on a growth tenant', function (): void {
    $shop = receiptShop(growth: true);
    $owner = receiptStaff($shop, RoleSlug::ShopOwner);
    $order = receiptOrder($shop, 120);

    payOrder($this, $shop, $owner, $order, 120);

    $receipt = OrderReceipt::withoutGlobalScopes()->sole();
    expect($receipt->receipt_number)->toBe('RC-0001');

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Payment completed. No further payment is required.')
        ->assertSee('View receipt');

    $this->actingAs($owner)
        ->get(route('orders.receipts.show', $order))
        ->assertOk()
        ->assertSee('Paid in full');
});
