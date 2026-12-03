<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function versionShop(string $slug = 'version-shop'): array
{
    $shop = Company::factory()->create(['slug' => $slug, 'setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

test('staff version endpoint returns a version and etag then 304 when unchanged', function (): void {
    [$shop, $owner] = versionShop();
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    $first = $this->actingAs($owner)->getJson(route('orders.version', $order));
    $first->assertOk()
        ->assertJsonStructure(['version', 'status'])
        ->assertHeader('ETag');

    $etag = $first->headers->get('ETag');

    $this->actingAs($owner)
        ->getJson(route('orders.version', $order), ['If-None-Match' => $etag])
        ->assertStatus(304);
});

test('staff version endpoint refuses other tenants and guests', function (): void {
    [$shop, $owner] = versionShop();
    $otherShop = Company::factory()->create();
    $outsider = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $otherShop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($outsider)->getJson(route('orders.version', $order))->assertNotFound();
    $this->getJson(route('orders.version', $order))->assertNotFound();
});

test('public version endpoint requires the right token and tenant', function (): void {
    [$shop] = versionShop('public-version-shop');
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    $url = fn (string $s, string $token) => route('public.orders.version', ['shop' => $s, 'token' => $token]);

    $this->getJson($url($shop->slug, 'wrong-token'))->assertNotFound();
    $this->getJson($url('no-such-shop', (string) $order->tracking_token))->assertNotFound();

    // Same token under a different tenant slug must not resolve.
    $otherShop = Company::factory()->create(['slug' => 'other-tenant-shop']);
    $this->getJson($url($otherShop->slug, (string) $order->tracking_token))->assertNotFound();

    $this->getJson($url($shop->slug, (string) $order->tracking_token))
        ->assertOk()
        ->assertJsonStructure(['version', 'status']);
});

test('version changes when status proof or payment changes', function (): void {
    [$shop, $owner] = versionShop();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::NewRequest,
    ]);

    $version = fn () => $this->actingAs($owner)
        ->getJson(route('orders.version', $order))
        ->json('version');

    $initial = $version();

    OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'version' => 1,
    ]);
    Cache::flush();
    expect($version())->not->toBe($initial);

    $withProof = $version();

    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
    ]);
    Cache::flush();
    expect($version())->not->toBe($withProof);

    $withPayment = $version();

    OrderStatusHistory::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'to_status' => PrintOrderStatus::UnderReview,
    ]);
    Cache::flush();
    expect($version())->not->toBe($withPayment);
});
