<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function orderCustomerViewShop(): array
{
    $shop = Company::factory()->create(['setup_completed' => true, 'slug' => 'review-shop']);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

test('order page shows the review and send tab to shop staff', function (): void {
    [$shop, $owner] = orderCustomerViewShop();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'job_type' => 'flyers',
        'quoted_amount' => 120,
        'amount_paid' => 40,
    ]);

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('id="tab-review"', false)
        ->assertSee('Review & send')
        ->assertSee('Approve customer view', false)
        ->assertSee('WhatsApp message', false)
        ->assertSee('customer-view/approve', false)
        ->assertSee('customer-view/send', false);
});

test('owner can approve the customer view and the approval is recorded', function (): void {
    [$shop, $owner] = orderCustomerViewShop();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'customer_note' => 'Please collect after 4pm',
    ]);

    $this->actingAs($owner)
        ->post(route('orders.customer-view.approve', $order))
        ->assertRedirect(route('orders.show', $order).'#review')
        ->assertSessionHas('success', 'Customer view approved.');

    $order->refresh();

    expect($order->customer_view_reviewed_at)->not->toBeNull()
        ->and($order->customer_view_reviewed_by_user_id)->toBe($owner->id)
        ->and(strlen((string) $order->customer_view_fingerprint))->toBe(64);

    expect(OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'Customer view approved')
        ->exists())->toBeTrue();
});

test('send is refused until the customer view is approved', function (): void {
    [$shop, $owner] = orderCustomerViewShop();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
    ]);

    $this->actingAs($owner)
        ->from(route('orders.show', $order))
        ->post(route('orders.customer-view.send', $order))
        ->assertSessionHasErrors('customer_view');

    expect(OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'Customer tracking link opened in WhatsApp')
        ->exists())->toBeFalse();
});

test('approved customer view can be sent on whatsapp and file visibility changes require approval again', function (): void {
    [$shop, $owner] = orderCustomerViewShop();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
    ]);
    $file = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'source' => 'shop',
        'visibility' => 'shared_with_customer',
        'original_name' => 'shared-proof.pdf',
    ]);

    $this->actingAs($owner)
        ->post(route('orders.customer-view.approve', $order))
        ->assertRedirect();

    $order->refresh();
    $approvedFingerprint = $order->customer_view_fingerprint;

    $file->forceFill(['visibility' => 'internal'])->save();

    $this->actingAs($owner)
        ->from(route('orders.show', $order))
        ->post(route('orders.customer-view.send', $order))
        ->assertSessionHasErrors('customer_view');

    $this->actingAs($owner)
        ->post(route('orders.customer-view.approve', $order))
        ->assertRedirect(route('orders.show', $order).'#review');

    $order->refresh();
    expect($order->customer_view_fingerprint)->not->toBe($approvedFingerprint);

    $response = $this->actingAs($owner)
        ->post(route('orders.customer-view.send', $order));

    $response->assertRedirect();
    $location = $response->headers->get('Location');
    expect($location)->not->toBeNull()
        ->and(str_starts_with((string) $location, 'https://wa.me/'))->toBeTrue()
        ->and(str_contains((string) $location, (string) $order->tracking_token))->toBeTrue();

    expect(OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'Customer tracking link opened in WhatsApp')
        ->exists())->toBeTrue();
});

test('staff without the customer view permission cannot review or send', function (): void {
    [$shop] = orderCustomerViewShop();
    $designer = User::factory()->withRole(RoleSlug::Designer->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'assigned_to_user_id' => $designer->id,
    ]);

    $this->actingAs($designer)
        ->post(route('orders.customer-view.approve', $order))
        ->assertForbidden();

    $this->actingAs($designer)
        ->post(route('orders.customer-view.send', $order))
        ->assertForbidden();

    $this->actingAs($designer)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertDontSee('What the customer sees', false)
        ->assertDontSee('Approve customer view', false)
        ->assertDontSee('customer-view/approve', false);
});

test('customer view actions are tenant scoped', function (): void {
    [$shop, $owner] = orderCustomerViewShop();
    $otherShop = Company::factory()->create();
    $order = PrintOrder::factory()->create(['tenant_id' => $otherShop->id]);

    $this->actingAs($owner)
        ->post(route('orders.customer-view.approve', $order))
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(route('orders.customer-view.send', $order))
        ->assertNotFound();
});
