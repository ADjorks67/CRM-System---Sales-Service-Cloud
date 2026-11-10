<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('customers can look up an order with reference and last four phone digits', function () {
    $shop = Company::factory()->create(['setup_completed' => true, 'slug' => 'lookup-shop']);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'phone' => '0244123456',
        'phone_normalized' => '+233244123456',
    ]);

    $token = Str::random(48);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'reference' => 'ORD-LOOKUP-1',
        'tracking_token' => $token,
    ]);

    $this->post(route('public.orders.track.lookup.store', $shop->slug), [
        'reference' => 'ORD-LOOKUP-1',
        'phone_last4' => '3456',
    ])->assertRedirect(route('public.orders.track', ['shop' => $shop->slug, 'token' => $token]));

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $token]))
        ->assertOk()
        ->assertSee('Order progress', false);
});

test('wrong lookup combination shows a generic error', function () {
    $shop = Company::factory()->create(['setup_completed' => true, 'slug' => 'lookup-shop-2']);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    $this->from(route('public.orders.track.lookup', $shop->slug))
        ->post(route('public.orders.track.lookup.store', $shop->slug), [
            'reference' => 'MISSING',
            'phone_last4' => '9999',
        ])
        ->assertRedirect(route('public.orders.track.lookup', $shop->slug))
        ->assertSessionHasErrors('reference');
});

test('revoked tracking token stops working', function () {
    $shop = Company::factory()->create(['setup_completed' => true, 'slug' => 'revoke-shop']);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $token = Str::random(48);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'tracking_token' => $token,
    ]);

    $this->actingAs($owner)
        ->post(route('orders.tracking.revoke', $order))
        ->assertRedirect();

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $token]))
        ->assertNotFound();
});
