<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderFile;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function makeShop(array $overrides = []): array
{
    $shop = Company::factory()->create(array_merge([
        'slug' => 'forms-shop',
        'setup_completed' => true,
        'orders_paused' => false,
        'settings' => ['deposit_percent' => 30, 'momo_number' => '0240001111'],
    ], $overrides));

    $branch = Branch::factory()->create([
        'tenant_id' => $shop->id,
        'is_primary' => true,
    ]);

    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
    ]);

    return compact('shop', 'branch', 'staff');
}

test('public order requires core fields', function (): void {
    ['shop' => $shop] = makeShop();

    $this->from(route('public.orders.create', $shop->slug))
        ->post(route('public.orders.store', $shop->slug), [])
        ->assertRedirect()
        ->assertSessionHasErrors(['name', 'phone', 'job_type', 'consent']);
});

test('public order stores specifications email fulfillment and artwork', function (): void {
    ['shop' => $shop] = makeShop(['slug' => 'artwork-shop']);

    $pdf = UploadedFile::fake()->create('brief.pdf', 120, 'application/pdf');

    $response = $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama Mensah',
        'phone' => '0241234567',
        'email' => 'ama@example.com',
        'job_type' => 'flyers',
        'quantity' => 200,
        'specifications' => [
            'size' => 'a5',
            'paper_type' => 'glossy',
            'color' => 'full_colour',
            'sides' => 'double',
            'finishing' => 'trim',
            'has_artwork' => 'ready',
        ],
        'instructions' => 'Keep bleed',
        'fulfillment_preference' => 'delivery',
        'delivery_address' => '12 Market Road',
        'consent' => '1',
        'files' => [$pdf],
    ]);

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->first();
    $customer = Customer::withoutGlobalScopes()->find($order?->customer_id);
    $file = OrderFile::withoutGlobalScopes()->where('print_order_id', $order?->id)->first();

    expect($order)->not->toBeNull()
        ->and($order->fulfillment_preference)->toBe('delivery')
        ->and($order->specifications['size'] ?? null)->toBe('a5')
        ->and($order->specifications['color'] ?? null)->toBe('full_colour')
        ->and($customer?->email)->toBe('ama@example.com')
        ->and($file)->not->toBeNull()
        ->and($file->kind)->toBe('artwork')
        ->and((int) $file->tenant_id)->toBe((int) $shop->id);

    Storage::disk('tenant_files')->assertExists($file->path);

    $response->assertRedirect(route('public.orders.confirmation', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
    ]));
});

test('public order rejects oversized artwork', function (): void {
    ['shop' => $shop] = makeShop(['slug' => 'big-file-shop']);

    $this->from(route('public.orders.create', $shop->slug))
        ->post(route('public.orders.store', $shop->slug), [
            'name' => 'Kojo',
            'phone' => '0541112233',
            'job_type' => 'banner',
            'quantity' => 1,
            'consent' => '1',
            'files' => [UploadedFile::fake()->create('huge.pdf', 110000, 'application/pdf')],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['files.0']);
});

test('staff can record partial payments and balance stays accurate', function (): void {
    ['shop' => $shop, 'staff' => $staff] = makeShop(['slug' => 'pay-forms']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'payment_status' => 'unpaid',
    ]);

    $this->actingAs($staff)
        ->post(route('payments.record.store', $order), [
            'amount' => 40,
            'method' => 'cash',
            'reference' => 'RCPT-1',
            'notes' => 'Deposit',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])
        ->assertRedirect();

    $order->refresh();
    expect((float) $order->amount_paid)->toBe(40.0)
        ->and($order->payment_status)->toBe('partial')
        ->and($order->balanceDue())->toBe('60.00')
        ->and($order->isFullyPaid())->toBeFalse();

    $payment = OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->first();
    expect($payment)->not->toBeNull()
        ->and((int) $payment->recorded_by_user_id)->toBe((int) $staff->id)
        ->and($payment->notes)->toBe('Deposit');

    $this->actingAs($staff)
        ->post(route('payments.record.store', $order), [
            'amount' => 60,
            'method' => 'mobile_money',
        ])
        ->assertRedirect();

    $order->refresh();
    expect((float) $order->amount_paid)->toBe(100.0)
        ->and($order->payment_status)->toBe('paid')
        ->and($order->balanceDue())->toBe('0.00')
        ->and($order->isFullyPaid())->toBeTrue();
});

test('guest cannot record staff payments', function (): void {
    ['shop' => $shop] = makeShop(['slug' => 'guest-pay']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 50,
    ]);

    $this->post(route('payments.record.store', $order), [
        'amount' => 50,
        'method' => 'cash',
    ])->assertRedirect(route('login'));
});

test('staff from another shop cannot record payment', function (): void {
    ['shop' => $shop] = makeShop(['slug' => 'tenant-a']);
    ['staff' => $intruder] = makeShop(['slug' => 'tenant-b']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 80,
    ]);

    $this->actingAs($intruder)
        ->post(route('payments.record.store', $order), [
            'amount' => 80,
            'method' => 'cash',
        ])
        ->assertNotFound();
});

test('staff can update order details and upload artwork', function (): void {
    ['shop' => $shop, 'staff' => $staff] = makeShop(['slug' => 'staff-edit']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'other',
        'quantity' => 1,
        'instructions' => 'Walk-in',
    ]);

    $this->actingAs($staff)
        ->put(route('orders.details.update', $order), [
            'job_type' => 'business_cards',
            'quantity' => 500,
            'specifications' => [
                'size' => 'business_card',
                'paper_type' => 'cardstock',
                'color' => 'full_colour',
                'sides' => 'double',
                'has_artwork' => 'design',
            ],
            'instructions' => 'Matte finish',
            'fulfillment_preference' => 'collect',
            'customer_email' => 'client@example.com',
            'customer_name' => 'Updated Client',
            'customer_phone' => '0201112233',
        ])
        ->assertRedirect();

    $order->refresh();
    $customer = Customer::withoutGlobalScopes()->find($order->customer_id);

    expect($order->job_type)->toBe('business_cards')
        ->and((int) $order->quantity)->toBe(500)
        ->and($order->specifications['paper_type'] ?? null)->toBe('cardstock')
        ->and($customer?->email)->not->toBe('client@example.com')
        ->and($customer?->name)->not->toBe('Updated Client');

    $this->actingAs($staff)
        ->post(route('orders.files.store', $order), [
            'files' => [UploadedFile::fake()->create('cards.pdf', 80, 'application/pdf')],
            'share_with_customer' => '0',
            'customer_label' => 'finished_work',
        ])
        ->assertRedirect();

    $file = OrderFile::withoutGlobalScopes()->where('print_order_id', $order->id)->first();
    expect($file)->not->toBeNull()
        ->and((int) $file->tenant_id)->toBe((int) $shop->id);
    Storage::disk('tenant_files')->assertExists($file->path);
});

test('customer payment claim cannot exceed outstanding balance when quoted', function (): void {
    ['shop' => $shop] = makeShop(['slug' => 'claim-cap']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 40,
        'payment_status' => 'partial',
        'tracking_token' => 'claim-token-1',
    ]);

    $this->from(route('public.orders.track', ['shop' => $shop->slug, 'token' => 'claim-token-1']))
        ->post(route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => 'claim-token-1']), [
            'amount' => 90,
            'method' => 'mobile_money',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['amount']);

    expect(OrderPayment::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(0);
});

test('order is not marked paid until recorded payments cover the quote', function (): void {
    ['shop' => $shop, 'staff' => $staff] = makeShop(['slug' => 'not-paid-yet']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 75,
        'amount_paid' => 0,
    ]);

    $this->actingAs($staff)
        ->post(route('payments.record.store', $order), [
            'amount' => 74.99,
            'method' => 'cash',
        ])
        ->assertRedirect();

    expect($order->fresh()->payment_status)->toBe('partial')
        ->and($order->fresh()->isFullyPaid())->toBeFalse();
});
