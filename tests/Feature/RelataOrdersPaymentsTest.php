<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

test('customer can claim payment and shop owner can confirm it in payments', function (): void {
    $shop = Company::factory()->create(['slug' => 'pay-shop', 'setup_completed' => true]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'tracking_token' => 'tok-pay-1',
    ]);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'tok-pay-1']), [
        'amount' => 100,
        'method' => 'mobile_money',
        'reference' => 'MM123',
    ])->assertRedirect();

    $payment = OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->first();
    expect($payment)->not->toBeNull()
        ->and($payment->recording_status)->toBe(PaymentRecordingStatus::AwaitingConfirmation);

    $this->actingAs($staff)
        ->post(route('payments.confirm', $payment))
        ->assertRedirect(route('payments.show', $payment));

    $histories = OrderPaymentHistory::withoutGlobalScopes()
        ->where('order_payment_id', $payment->id)
        ->orderByDesc('id')
        ->get();

    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($payment->fresh()->recorded_by_user_id)->toBe($staff->id)
        ->and($histories)->toHaveCount(2)
        ->and($histories->firstWhere('to_status', PaymentRecordingStatus::Confirmed->value)?->changed_by_user_id)->toBe($staff->id);
});

test('shop assistant can review starter payments with actor and timestamp history', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $shop->id,
        'can_decide_payments' => true,
    ]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 100]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 40,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($assistant)->get(route('payments.index'))->assertOk();
    $this->actingAs($assistant)->get(route('payments.show', $payment))->assertOk();
    $this->actingAs($assistant)->post(route('payments.confirm', $payment))->assertRedirect();

    $history = OrderPaymentHistory::withoutGlobalScopes()->where('order_payment_id', $payment->id)->latest()->first();
    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Confirmed)
        ->and($payment->fresh()->recorded_by_user_id)->toBe($assistant->id)
        ->and($history?->changed_by_user_id)->toBe($assistant->id)
        ->and($history?->created_at)->not->toBeNull()
        ->and($order->fresh()->amount_paid)->toBe('40.00');
});

test('rejected claims retain a review history and cannot later be confirmed', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($owner)
        ->post(route('payments.reject', $payment), ['reason' => 'Receipt amount does not match'])
        ->assertRedirect();
    $this->actingAs($owner)->post(route('payments.confirm', $payment))->assertRedirect();

    $histories = OrderPaymentHistory::withoutGlobalScopes()->where('order_payment_id', $payment->id)->get();

    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Rejected)
        ->and($histories)->toHaveCount(1)
        ->and($histories->first()?->changed_by_user_id)->toBe($owner->id)
        ->and($histories->first()?->rejection_reason)->toBe('Receipt amount does not match')
        ->and($histories->first()?->created_at)->not->toBeNull();

    $this->actingAs($owner)
        ->get(route('payments.show', $payment))
        ->assertSee('Reason: Receipt amount does not match');
});

test('payment rejection requires a reason and does not change an unreviewed claim', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($owner)
        ->from(route('payments.show', $payment))
        ->post(route('payments.reject', $payment), ['reason' => ''])
        ->assertRedirect(route('payments.show', $payment))
        ->assertSessionHasErrors('reason');

    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::AwaitingConfirmation)
        ->and(OrderPaymentHistory::withoutGlobalScopes()->where('order_payment_id', $payment->id)->exists())->toBeFalse();
});

test('shop assistant can reject a claim and audit the reason', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $shop->id,
        'can_decide_payments' => true,
    ]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($assistant)
        ->post(route('payments.reject', $payment), ['reason' => 'Reference does not match the receipt'])
        ->assertRedirect(route('payments.show', $payment));

    $history = OrderPaymentHistory::withoutGlobalScopes()->where('order_payment_id', $payment->id)->firstOrFail();
    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Rejected)
        ->and($history->changed_by_user_id)->toBe($assistant->id)
        ->and($history->rejection_reason)->toBe('Reference does not match the receipt');
});

test('shop assistant cannot view or review another tenant payment', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $other = Company::factory()->create();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $other->id]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $other->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($assistant)->get(route('payments.show', $payment))->assertNotFound();
    $this->actingAs($assistant)->post(route('payments.confirm', $payment))->assertNotFound();
});

test('shop owner can view payments desk organised by status', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 25,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 40,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 15,
        'recording_status' => PaymentRecordingStatus::Rejected,
    ]);

    $this->actingAs($owner)
        ->get(route('payments.index', ['status' => 'pending']))
        ->assertOk()
        ->assertSee('Pending', false)
        ->assertSee('GH₵ 25.00', false)
        ->assertDontSee('GH₵ 40.00', false)
        ->assertDontSee('GH₵ 15.00', false);

    $this->actingAs($owner)
        ->get(route('payments.index', ['status' => 'confirmed']))
        ->assertSee('GH₵ 40.00', false)
        ->assertDontSee('GH₵ 25.00', false)
        ->assertDontSee('GH₵ 15.00', false);

    $this->actingAs($owner)
        ->get(route('payments.index', ['status' => 'rejected']))
        ->assertSee('GH₵ 15.00', false)
        ->assertDontSee('GH₵ 25.00', false)
        ->assertDontSee('GH₵ 40.00', false);
});

test('duplicate confirmation attempts are rejected after the first review', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $shop->id,
        'can_decide_payments' => true,
    ]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 80]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 80,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($owner)->post(route('payments.confirm', $payment))->assertRedirect(route('payments.show', $payment));
    $this->actingAs($assistant)
        ->post(route('payments.confirm', $payment))
        ->assertRedirect(route('payments.show', $payment))
        ->assertSessionHas('error');

    expect($payment->fresh()->recording_status)->toBe(PaymentRecordingStatus::Confirmed)
        ->and($payment->fresh()->recorded_by_user_id)->toBe($owner->id)
        ->and(OrderPaymentHistory::withoutGlobalScopes()->where('order_payment_id', $payment->id)->where('to_status', 'confirmed')->count())->toBe(1);
});

test('order details show a payment summary and route payment work to the payments workspace', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 55,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Payment summary', false)
        ->assertSee('View payments', false)
        ->assertSee(route('payments.index', ['order' => $order->id]), false)
        ->assertSee(route('payments.record.order', $order), false)
        ->assertDontSee(route('payments.confirm', $payment), false)
        ->assertDontSee('Confirm payment', false);
});

test('shop assistant can record multiple payments against the same order', function (): void {
    Notification::fake();

    $shop = Company::factory()->create(['setup_completed' => true]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
    ]);

    $this->actingAs($assistant)
        ->get(route('payments.record.order', $order))
        ->assertOk()
        ->assertSee('Record a payment', false);

    $this->actingAs($assistant)
        ->post(route('payments.record.store', $order), [
            'amount' => 30,
            'method' => 'cash',
            'notes' => 'Deposit',
        ])
        ->assertRedirect();

    $this->actingAs($assistant)
        ->post(route('payments.record.store', $order), [
            'amount' => 70,
            'method' => 'mobile_money',
            'reference' => 'MOMO-BALANCE-1',
        ])
        ->assertRedirect();

    $payments = OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->get();
    $storedOrder = PrintOrder::withoutGlobalScopes()->findOrFail($order->id);

    expect($payments)->toHaveCount(2)
        ->and($storedOrder->amount_paid)->toBe('100.00')
        ->and($storedOrder->payment_status)->toBe('paid');
});

test('Growth owners retain manual payment recording from the order workspace', function (): void {
    Notification::fake();

    $shop = Company::factory()->create(['setup_completed' => true]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 80,
    ]);

    $this->actingAs($owner)
        ->get(route('payments.record.order', $order))
        ->assertOk();

    $this->actingAs($owner)
        ->post(route('payments.record.store', $order), [
            'amount' => 40,
            'method' => 'cash',
        ])
        ->assertRedirect(route('orders.show', $order));

    expect(OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(1)
        ->and(PrintOrder::withoutGlobalScopes()->findOrFail($order->id)->payment_status)->toBe('partial');
});

test('regenerating tracking token invalidates the old link', function (): void {
    $shop = Company::factory()->create(['slug' => 'track-shop', 'setup_completed' => true]);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'tracking_token' => 'old-token-xyz',
    ]);

    $this->actingAs($staff)
        ->post(route('orders.tracking.regenerate', $order))
        ->assertRedirect();

    $order->refresh();
    expect($order->tracking_token)->not->toBe('old-token-xyz');

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 'old-token-xyz']))
        ->assertNotFound();

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk();
});

test('file download is forbidden across tenants', function (): void {
    $shop = Company::factory()->create();
    $other = Company::factory()->create();
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $other->id]);
    $file = OrderFile::factory()->create([
        'tenant_id' => $other->id,
        'print_order_id' => $order->id,
        'path' => 'tenants/x/file.pdf',
    ]);

    Storage::disk('tenant_files')->put($file->path, 'pdf');

    $this->actingAs($staff)
        ->get(route('orders.files.download', [$order, $file]))
        ->assertNotFound();
});
