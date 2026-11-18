<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function acceptingShopForOtherFields(): Company
{
    $shop = Company::factory()->create([
        'slug' => 'other-fields-shop',
        'setup_completed' => true,
        'orders_paused' => false,
    ]);
    Branch::factory()->create([
        'tenant_id' => $shop->id,
        'is_primary' => true,
        'status' => 'live',
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    return $shop;
}

test('public form reveals other and delivery typing fields', function (): void {
    $shop = acceptingShopForOtherFields();

    $this->get(route('public.orders.create', $shop->slug))
        ->assertOk()
        ->assertSee('What do you need printed?')
        ->assertSee('Delivery address')
        ->assertSee('Describe the size')
        ->assertSee('Attach PDFs, images, or design files for this job')
        ->assertSee('Tap to add files')
        ->assertDontSee('WhatsApp');
});

test('something else requires a typed job description', function (): void {
    $shop = acceptingShopForOtherFields();

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Kojo',
        'phone' => '0245556677',
        'job_type' => 'other',
        'quantity' => 1,
        'consent' => '1',
    ])->assertSessionHasErrors('job_type_other');
});

test('delivery requires an address and stores other details', function (): void {
    $shop = acceptingShopForOtherFields();

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama',
        'phone' => '0245556688',
        'job_type' => 'other',
        'job_type_other' => 'Menu cards for a restaurant',
        'quantity' => 50,
        'fulfillment_preference' => 'delivery',
        'delivery_address' => '12 Ring Road, Accra near Goil',
        'specifications' => [
            'size' => 'other',
            'size_other' => 'A5 folded',
            'color' => 'full_colour',
        ],
        'consent' => '1',
    ])->assertRedirect();

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->latest('id')->first();

    expect($order)->not->toBeNull()
        ->and($order->job_type)->toBe('other')
        ->and($order->fulfillment_preference)->toBe('delivery')
        ->and($order->specifications['job_type_other'] ?? null)->toBe('Menu cards for a restaurant')
        ->and($order->specifications['delivery_address'] ?? null)->toBe('12 Ring Road, Accra near Goil')
        ->and($order->specifications['size_other'] ?? null)->toBe('A5 folded');
});
