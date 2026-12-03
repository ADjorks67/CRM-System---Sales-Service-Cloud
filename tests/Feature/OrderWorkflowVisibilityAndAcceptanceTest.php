<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function workflowProblemsOwner(Company $shop): User
{
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
}

test('tracking page displays customer and staff files selected for customer visibility', function (): void {
    $shop = Company::factory()->create(['slug' => 'workflow-files-shop', 'setup_completed' => true]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'tracking_token' => 'workflow-file-tracking-token',
    ]);
    OrderFile::factory()->fromCustomer()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'original_name' => 'customer-artwork.pdf',
        'visibility' => 'customer_upload',
    ]);
    OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'original_name' => 'shared-proof.pdf',
        'visibility' => 'shared_with_customer',
        'customer_label' => 'proof',
    ]);
    OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'original_name' => 'internal-notes.pdf',
        'visibility' => 'internal',
    ]);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('customer-artwork.pdf')
        ->assertSee('shared-proof.pdf')
        ->assertDontSee('internal-notes.pdf');
});

test('tracking file endpoint serves customer-visible files but rejects internal or mismatched files', function (): void {
    Storage::fake('tenant_files');
    $shop = Company::factory()->create(['slug' => 'workflow-private-files', 'setup_completed' => true]);
    $otherShop = Company::factory()->create(['slug' => 'workflow-other-files', 'setup_completed' => true]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'tracking_token' => 'visible-file-token',
    ]);
    $otherOrder = PrintOrder::factory()->create([
        'tenant_id' => $otherShop->id,
        'tracking_token' => 'other-file-token',
    ]);
    $shared = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'path' => 'shared.pdf',
        'visibility' => 'shared_with_customer',
    ]);
    $internal = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'path' => 'internal.pdf',
        'visibility' => 'internal',
    ]);
    $foreign = OrderFile::factory()->create([
        'tenant_id' => $otherShop->id,
        'print_order_id' => $otherOrder->id,
        'path' => 'foreign.pdf',
        'visibility' => 'shared_with_customer',
    ]);
    Storage::disk('tenant_files')->put('shared.pdf', '%PDF-1.4 test');
    Storage::disk('tenant_files')->put('internal.pdf', '%PDF-1.4 test');
    Storage::disk('tenant_files')->put('foreign.pdf', '%PDF-1.4 test');

    $this->get(route('public.orders.files.view', ['shop' => $shop->slug, 'token' => $order->tracking_token, 'file' => $shared->id]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('public.orders.files.view', ['shop' => $shop->slug, 'token' => $order->tracking_token, 'file' => $internal->id]))
        ->assertNotFound();
    $this->get(route('public.orders.files.view', ['shop' => $shop->slug, 'token' => $order->tracking_token, 'file' => $foreign->id]))
        ->assertNotFound();
    $this->get(route('public.orders.files.view', ['shop' => $shop->slug, 'token' => 'invalid-token', 'file' => $shared->id]))
        ->assertNotFound();
});

test('staff can change an artwork visibility and the change is recorded in order activity', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = workflowProblemsOwner($shop);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $file = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'visibility' => 'internal',
        'customer_label' => 'other',
    ]);

    $this->actingAs($owner)
        ->put(route('orders.files.visibility', [$order, $file]), [
            'share_with_customer' => '1',
            'customer_label' => 'other',
        ])
        ->assertRedirect(route('orders.show', $order).'#files');

    expect($file->fresh()->visibility)->toBe('shared_with_customer')
        ->and($file->fresh()->customer_label)->toBe('other')
        ->and(OrderStatusHistory::query()->withoutGlobalScopes()->where('tenant_id', $shop->id)->where('print_order_id', $order->id)->where('note', 'File shared with customer')->exists())->toBeTrue();
});

test('accepted orders keep the price field visible before production', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = workflowProblemsOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'quoted_amount' => null,
    ]);

    $this->actingAs($owner)->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('name="quoted_amount"', false);
});

test('acceptance pickup input is prefilled from the requested pickup time', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = workflowProblemsOwner($shop);
    $requestedPickup = now()->addDays(2)->startOfHour();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::NewRequest,
        'requested_deadline_at' => $requestedPickup,
        'confirmed_deadline_at' => null,
    ]);

    $this->actingAs($owner)->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('value="'.$requestedPickup->format('Y-m-d\\TH:i').'"', false);
});

test('accepting an order saves the quote pickup and status together', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = workflowProblemsOwner($shop);
    $requestedPickup = now()->addDays(3)->startOfHour();
    $confirmedPickup = $requestedPickup->copy()->addHours(2);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::NewRequest,
        'requested_deadline_at' => $requestedPickup,
        'confirmed_deadline_at' => null,
        'quoted_amount' => null,
    ]);

    $this->actingAs($owner)->post(route('orders.accept', $order), [
        'quoted_amount' => '125.50',
        'confirmed_deadline_at' => $confirmedPickup->format('Y-m-d\\TH:i'),
        'customer_note' => 'Your design proof is ready for review.',
    ])->assertRedirect(route('orders.show', $order).'#details');

    $order->refresh();
    expect($order->status)->toBe(PrintOrderStatus::Confirmed)
        ->and((float) $order->quoted_amount)->toBe(125.5)
        ->and($order->confirmed_deadline_at?->format('Y-m-d H:i'))->toBe($confirmedPickup->format('Y-m-d H:i'))
        ->and($order->customer_note)->toBe('Your design proof is ready for review.')
        ->and(OrderStatusHistory::query()->withoutGlobalScopes()->where('tenant_id', $shop->id)->where('print_order_id', $order->id)->where('note', 'like', 'Pickup time changed%')->exists())->toBeTrue();

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Pickup moved')
        ->assertSee('Your design proof is ready for review.');
});

test('changing an existing quote requires an audit reason', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = workflowProblemsOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'quoted_amount' => 100,
    ]);

    $this->actingAs($owner)->post(route('orders.confirm-price', $order), ['quoted_amount' => '125'])
        ->assertSessionHasErrors('change_reason');
    expect((float) $order->fresh()->quoted_amount)->toBe(100.0);

    $this->post(route('orders.confirm-price', $order), [
        'quoted_amount' => '125',
        'change_reason' => 'Extra finishing requested by customer',
    ])->assertRedirect(route('orders.show', $order).'#details');

    expect((float) $order->fresh()->quoted_amount)->toBe(125.0)
        ->and(OrderStatusHistory::query()->withoutGlobalScopes()->where('tenant_id', $shop->id)->where('print_order_id', $order->id)->where('note', 'like', '%Extra finishing requested by customer%')->exists())->toBeTrue();
});
