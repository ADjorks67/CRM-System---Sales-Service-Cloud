<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Orders\ManualOrderService;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function integrityShop(): array
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

test('reorder copies files to new paths and they survive retention cleanup of the original', function (): void {
    [$shop, $owner] = integrityShop();
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'status' => PrintOrderStatus::Completed,
    ]);

    $oldPath = 'tenants/old/orders/'.$order->tracking_token.'/files/1.pdf';
    Storage::disk('tenant_files')->put($oldPath, 'PDF-CONTENT');
    OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'disk' => 'tenant_files',
        'path' => $oldPath,
        'original_name' => 'artwork.pdf',
        'kind' => 'artwork',
    ]);

    $newOrder = app(TenantContext::class)->runAs(
        (int) $shop->id,
        fn () => app(ManualOrderService::class)->reorder($order, $owner),
    );
    $newFile = $newOrder->files()->withoutGlobalScopes()->sole();

    expect($newFile->path)->not->toBe($oldPath)
        ->and($newFile->path)->not->toBe('pending')
        ->and(Storage::disk('tenant_files')->get($newFile->path))->toBe('PDF-CONTENT');

    // Age the original past retention; the new order is still open.
    DB::table('print_orders')->where('id', $order->id)->update(['updated_at' => now()->subDays(40)]);
    $this->artisan('relata:retention-cleanup', ['--days' => 30])->assertSuccessful();

    expect(Storage::disk('tenant_files')->exists($oldPath))->toBeFalse()
        ->and(OrderFile::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(0)
        ->and(Storage::disk('tenant_files')->exists($newFile->path))->toBeTrue()
        ->and(Storage::disk('tenant_files')->get($newFile->path))->toBe('PDF-CONTENT');
});

test('retention cleanup refuses to delete a path still referenced by another row', function (): void {
    [$shop, $owner] = integrityShop();
    $sharedPath = 'tenants/shared/orders/token/files/9.pdf';
    Storage::disk('tenant_files')->put($sharedPath, 'SHARED');

    $oldOrder = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Completed,
    ]);
    $activeOrder = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Production,
    ]);

    foreach ([$oldOrder, $activeOrder] as $order) {
        OrderFile::factory()->create([
            'tenant_id' => $shop->id,
            'print_order_id' => $order->id,
            'disk' => 'tenant_files',
            'path' => $sharedPath,
            'kind' => 'artwork',
        ]);
    }

    DB::table('print_orders')->where('id', $oldOrder->id)->update(['updated_at' => now()->subDays(40)]);
    $this->artisan('relata:retention-cleanup', ['--days' => 30])->assertSuccessful();

    expect(Storage::disk('tenant_files')->exists($sharedPath))->toBeTrue()
        ->and($activeOrder->files()->withoutGlobalScopes()->where('path', $sharedPath)->exists())->toBeTrue();
});

test('repair command gives shared-path rows their own copies and is re-runnable', function (): void {
    [$shop] = integrityShop();
    $sharedPath = 'tenants/legacy/orders/token/files/7.pdf';
    Storage::disk('tenant_files')->put($sharedPath, 'LEGACY');

    $orders = PrintOrder::factory()->count(2)->create(['tenant_id' => $shop->id]);
    foreach ($orders as $order) {
        OrderFile::factory()->create([
            'tenant_id' => $shop->id,
            'print_order_id' => $order->id,
            'disk' => 'tenant_files',
            'path' => $sharedPath,
            'kind' => 'artwork',
        ]);
    }

    $this->artisan('relata:repair-order-file-paths')->assertSuccessful();

    $files = OrderFile::withoutGlobalScopes()->orderBy('id')->get();
    expect($files)->toHaveCount(2)
        ->and($files[0]->path)->toBe($sharedPath)
        ->and($files[1]->path)->not->toBe($sharedPath)
        ->and(Storage::disk('tenant_files')->get($files[1]->path))->toBe('LEGACY');

    $this->artisan('relata:repair-order-file-paths')
        ->expectsOutputToContain('No shared order file paths')
        ->assertSuccessful();
});
