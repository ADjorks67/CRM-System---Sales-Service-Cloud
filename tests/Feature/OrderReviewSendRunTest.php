<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function reviewRunFixtures(): array
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

test('review and send and proofs share one tab with each proof version shown once', function (): void {
    [$shop, $owner] = reviewRunFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::AwaitingApproval,
        'job_type' => 'design',
        'quoted_amount' => 100,
        'amount_paid' => 100,
    ]);
    OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'version' => 1,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($owner)->get(route('orders.show', $order))->assertOk();

    $response->assertSee('Review &amp; send', false)
        ->assertSee('What the customer sees', false)
        ->assertSee('Proof for customer', false)
        ->assertDontSee('Proofs by version', false)
        ->assertDontSee('id="tab-proofs"', false);

    // The proof version is listed exactly once — in the merged tab, not
    // duplicated inside the Files tab. "Approve on behalf" only renders
    // inside the proofs list.
    expect(substr_count($response->getContent(), 'Approve on behalf'))->toBe(1);
});

test('record payment is hidden and marked paid in full when the balance is zero', function (): void {
    [$shop, $owner] = reviewRunFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Production,
        'quoted_amount' => 100,
        'amount_paid' => 100,
    ]);

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Paid in full')
        ->assertDontSee(route('payments.record.order', $order), false);

    $this->actingAs($owner)
        ->get(route('payments.record.order', $order))
        ->assertRedirect(route('orders.show', $order));
});

test('the customer payment form is hidden on the tracking page when paid in full', function (): void {
    [$shop] = reviewRunFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'tracking_token' => 'paid-token-123',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Payment completed')
        ->assertDontSee('I have paid', false);
});

test('pending payment claims are capped per customer across orders', function (): void {
    [$shop] = reviewRunFixtures();
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    foreach (range(1, 5) as $i) {
        $other = PrintOrder::factory()->create([
            'tenant_id' => $shop->id,
            'customer_id' => $customer->id,
            'tracking_token' => 'cap-token-'.$i,
        ]);
        OrderPayment::factory()->create([
            'tenant_id' => $shop->id,
            'print_order_id' => $other->id,
            'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
        ]);
    }

    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'quoted_amount' => 100,
        'tracking_token' => 'cap-target',
    ]);

    $this->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => $order->tracking_token]), [
        'amount' => 50,
        'method' => 'mobile_money',
    ])->assertSessionHasErrors('amount');

    expect(OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation->value)
        ->count())->toBe(0);
});

test('staff overpayment needs owner approval and a reason', function (): void {
    [$shop, $owner] = reviewRunFixtures();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    $payload = [
        'amount' => 150,
        'method' => PaymentMethod::Cash->value,
        'overpayment_reason' => 'Customer paid extra by mistake',
    ];

    // Non-owner staff cannot record an overpayment at all.
    $this->actingAs($assistant)
        ->post(route('payments.record.store', $order), $payload)
        ->assertSessionHasErrors('amount');

    // Owner still needs the reason.
    $this->actingAs($owner)
        ->post(route('payments.record.store', $order), ['amount' => 150, 'method' => PaymentMethod::Cash->value])
        ->assertSessionHasErrors('overpayment_reason');

    // Owner with a reason succeeds and the reason lands in the notes.
    $this->actingAs($owner)
        ->post(route('payments.record.store', $order), $payload)
        ->assertRedirect();

    $payment = OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->sole();
    expect($payment->notes)->toContain('Customer paid extra by mistake');
});

test('duplicate public payment claims and proof responses are ignored', function (): void {
    [$shop] = reviewRunFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'tracking_token' => 'dup-token',
    ]);

    $claim = [
        'amount' => 40,
        'method' => 'mobile_money',
        'reference' => 'MM-'.uniqid(),
    ];
    $url = route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => $order->tracking_token]);

    $this->post($url, $claim)->assertSessionHasNoErrors();
    $this->post($url, $claim)->assertSessionHasErrors('amount');

    expect(OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation->value)
        ->count())->toBe(1);

    // Proof response double-submit only records one history entry.
    $proof = OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'version' => 1,
        'status' => 'pending',
    ]);
    $proofUrl = route('public.orders.proofs.respond', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
        'proof' => $proof->id,
    ]);

    $this->post($proofUrl, ['decision' => 'approved', 'comment' => 'Looks good'])->assertSessionHasNoErrors();
    $this->post($proofUrl, ['decision' => 'approved', 'comment' => 'Looks good'])->assertSessionHasNoErrors();

    expect(OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'like', 'Customer approved proof%')
        ->count())->toBe(1);
});
