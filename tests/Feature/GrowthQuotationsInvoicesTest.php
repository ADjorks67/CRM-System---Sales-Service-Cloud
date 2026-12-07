<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OrderPayment;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.starter.price_ghs' => 60,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

function growthQuotationShop(): Company
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    return $shop;
}

function growthOwner(Company $shop): User
{
    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
}

test('starter is redirected away from quotations', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    $this->actingAs($owner)->get(route('quotations.index'))->assertRedirect(route('billing.index'));
    $this->actingAs($owner)->get(route('invoices.create'))->assertRedirect(route('billing.index'));
});

test('growth shop can create quotation invoice and accept updates order price', function (): void {
    $shop = growthQuotationShop();
    $owner = growthOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => null]);

    $this->actingAs($owner)
        ->post(route('quotations.store'), [
            'print_order_id' => $order->id,
            'customer_id' => $customer->id,
            'total' => 175.5,
        ])
        ->assertRedirect();

    $quotation = Quotation::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect($quotation->reference)->toStartWith('QT-'.$shop->id.'-')
        ->and((float) $quotation->total)->toBe(175.5)
        ->and($quotation->public_token)->not->toBeNull()
        ->and($quotation->issued_by_user_id)->toBe($owner->id);

    $this->actingAs($owner)
        ->get(route('quotations.show', $quotation))
        ->assertOk()
        ->assertSee($quotation->reference);

    $this->actingAs($owner)
        ->get(route('quotations.print', $quotation))
        ->assertOk()
        ->assertSee($quotation->reference);

    $this->actingAs($owner)
        ->post(route('quotations.accept', $quotation))
        ->assertRedirect();

    expect((float) $order->fresh()->quoted_amount)->toBe(175.5);

    $this->actingAs($owner)
        ->get(route('invoices.create', ['quotation_id' => $quotation->id]))
        ->assertOk()
        ->assertSee($customer->name);

    $this->actingAs($owner)
        ->post(route('invoices.store'), [
            'quotation_id' => $quotation->id,
            'customer_id' => $customer->id,
            'total' => 175.5,
        ])
        ->assertRedirect();

    $invoice = Invoice::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect($invoice->reference)->toStartWith('INV-'.$shop->id.'-')
        ->and($invoice->quotation_id)->toBe($quotation->id)
        ->and($invoice->public_token)->not->toBeNull();

    $this->actingAs($owner)
        ->get(route('invoices.print', $invoice))
        ->assertOk()
        ->assertSee($invoice->reference);
});

test('quotation store totals line items minus discount and preview renders a pdf', function (): void {
    $shop = growthQuotationShop();
    $owner = growthOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($owner)
        ->post(route('quotations.store'), [
            'customer_id' => $customer->id,
            'discount' => 20,
            'line_items' => [
                ['description' => 'Banners', 'qty' => 2, 'unit_price' => 100],
                ['description' => 'Cards', 'qty' => 1, 'unit_price' => 50],
                ['description' => '', 'qty' => 5, 'unit_price' => 10],
            ],
        ])
        ->assertRedirect();

    $quotation = Quotation::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect((float) $quotation->subtotal)->toBe(250.0)
        ->and((float) $quotation->discount)->toBe(20.0)
        ->and((float) $quotation->total)->toBe(230.0)
        ->and($quotation->line_items)->toHaveCount(2);

    $this->actingAs($owner)
        ->post(route('quotations.preview'), [
            'customer_id' => $customer->id,
            'line_items' => [
                ['description' => 'Banners', 'qty' => 2, 'unit_price' => 100],
            ],
        ])
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('invoice document nets confirmed order payments into the balance due', function (): void {
    $shop = growthQuotationShop();
    $owner = growthOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 300]);

    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 120,
        'recording_status' => PaymentRecordingStatus::Confirmed,
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 500,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    $this->actingAs($owner)
        ->post(route('invoices.store'), [
            'print_order_id' => $order->id,
            'customer_id' => $customer->id,
            'line_items' => [
                ['description' => 'Order '.$order->reference, 'qty' => 1, 'unit_price' => 300],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();

    $this->actingAs($owner)
        ->get(route('invoices.show', $invoice))
        ->assertOk()
        ->assertSee('Balance due')
        ->assertSee('GH₵ 120.00')
        ->assertSee('GH₵ 180.00');
});

test('public quotation link shows the document and accepts or declines once', function (): void {
    $shop = growthQuotationShop();
    $owner = growthOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($owner)
        ->post(route('quotations.store'), [
            'customer_id' => $customer->id,
            'delivery' => 'send',
            'line_items' => [
                ['description' => 'Banners', 'qty' => 1, 'unit_price' => 100],
            ],
        ])
        ->assertRedirect();

    $quotation = Quotation::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect($quotation->status)->toBe('sent');

    $url = route('public.orders.billing.quotation', ['shop' => $shop->slug, 'token' => $quotation->public_token]);

    $this->get($url)
        ->assertOk()
        ->assertSee($quotation->reference)
        ->assertSee('Accept quotation')
        ->assertSee('Decline');

    $this->post(route('public.orders.billing.quotation.respond', [
        'shop' => $shop->slug,
        'token' => $quotation->public_token,
    ]), ['decision' => 'accept'])->assertRedirect();

    expect($quotation->fresh()->status)->toBe('accepted');

    // Second response is ignored.
    $this->post(route('public.orders.billing.quotation.respond', [
        'shop' => $shop->slug,
        'token' => $quotation->public_token,
    ]), ['decision' => 'decline'])->assertRedirect();

    expect($quotation->fresh()->status)->toBe('accepted');

    $this->get($url)->assertOk()->assertDontSee('Accept quotation');
});

test('public invoice link renders the document pdf and page', function (): void {
    $shop = growthQuotationShop();
    $owner = growthOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($owner)
        ->post(route('invoices.store'), [
            'customer_id' => $customer->id,
            'delivery' => 'send',
            'line_items' => [
                ['description' => 'Banners', 'qty' => 1, 'unit_price' => 100],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();

    $this->get(route('public.orders.billing.invoice', ['shop' => $shop->slug, 'token' => $invoice->public_token]))
        ->assertOk()
        ->assertSee($invoice->reference);

    $this->get(route('public.orders.billing.invoice.pdf', ['shop' => $shop->slug, 'token' => $invoice->public_token]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('quotation and invoice pdf endpoints render', function (): void {
    $shop = growthQuotationShop();
    $owner = growthOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($owner)->post(route('quotations.store'), [
        'customer_id' => $customer->id,
        'line_items' => [['description' => 'Banners', 'qty' => 1, 'unit_price' => 100]],
    ]);
    $this->actingAs($owner)->post(route('invoices.store'), [
        'customer_id' => $customer->id,
        'line_items' => [['description' => 'Banners', 'qty' => 1, 'unit_price' => 100]],
    ]);

    $quotation = Quotation::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    $invoice = Invoice::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();

    $this->actingAs($owner)
        ->get(route('quotations.pdf', $quotation))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($owner)
        ->get(route('invoices.pdf', $invoice))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
