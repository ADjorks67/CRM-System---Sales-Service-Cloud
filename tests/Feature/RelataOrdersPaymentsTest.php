<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

test('customer can claim payment and staff can confirm', function (): void {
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
        ->post(route('orders.payments.confirm', [$order, $payment]))
        ->assertRedirect();

    expect($order->fresh()->payment_status)->toBe('paid');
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
