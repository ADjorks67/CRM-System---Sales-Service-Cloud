<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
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

function makeOrderArchiveOwner(Company $shop): User
{
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
}

test('closed orders are excluded from open tabs but remain searchable and directly accessible', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = makeOrderArchiveOwner($shop);
    $completed = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'status' => PrintOrderStatus::Completed, 'reference' => 'ARCH-COMPLETE']);
    PrintOrder::factory()->create(['tenant_id' => $shop->id, 'status' => PrintOrderStatus::Cancelled, 'reference' => 'ARCH-CANCELLED']);

    $this->actingAs($owner)->get(route('orders.index', ['workflow' => 'all']))
        ->assertOk()->assertDontSee('ARCH-COMPLETE')->assertDontSee('ARCH-CANCELLED');
    $this->actingAs($owner)->get(route('orders.index', ['q' => 'ARCH-COMPLETE']))
        ->assertOk()->assertSee('ARCH-COMPLETE');
    $this->actingAs($owner)->get(route('orders.show', $completed))
        ->assertOk()->assertSee('Completed on');
    expect($owner->can('update', $completed))->toBeFalse();
});

test('completed orders with a balance remain in outstanding filters and payment recording', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = makeOrderArchiveOwner($shop);
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Completed,
        'reference' => 'ARCH-BALANCE',
        'quoted_amount' => 100,
        'amount_paid' => 40,
        'payment_status' => 'partial',
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Cancelled,
        'reference' => 'ARCH-CANCELLED-BALANCE',
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    $this->actingAs($owner)->get(route('today'))->assertOk()->assertViewHas('outstandingCount', 1);
    $this->actingAs($owner)->get(route('orders.index', ['filter' => 'outstanding']))
        ->assertOk()->assertViewHas('orders', fn ($orders): bool => $orders->total() === 1)->assertSee('ARCH-BALANCE');
    $this->actingAs($owner)->get(route('payments.record.orders'))
        ->assertOk()->assertViewHas('orders', fn ($orders): bool => $orders->total() === 1)->assertSee('ARCH-BALANCE');
});

test('history contains only completed tenant jobs and reorder creates a new job for the same customer', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = makeOrderArchiveOwner($shop);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);
    $completed = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'status' => PrintOrderStatus::Completed,
        'reference' => 'ARCH-REORDER',
        'job_type' => 'flyers',
        'quantity' => 25,
        'specifications' => ['size' => 'A5'],
    ]);
    OrderStatusHistory::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $completed->id,
        'to_status' => PrintOrderStatus::Completed,
    ]);
    OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $completed->id,
        'path' => 'shops/'.$shop->id.'/artwork/original.pdf',
        'original_name' => 'original.pdf',
    ]);
    Storage::fake('tenant_files');
    Storage::disk('tenant_files')
        ->put('shops/'.$shop->id.'/artwork/original.pdf', 'PDF-CONTENT');
    PrintOrder::factory()->create(['tenant_id' => $shop->id, 'status' => PrintOrderStatus::Production, 'reference' => 'ARCH-STILL-OPEN']);
    $otherShop = Company::factory()->create(['setup_completed' => true]);
    PrintOrder::factory()->create(['tenant_id' => $otherShop->id, 'status' => PrintOrderStatus::Completed, 'reference' => 'ARCH-OTHER-TENANT']);

    $this->actingAs($owner)->get(route('history.index'))
        ->assertOk()->assertSee('ARCH-REORDER')->assertDontSee('ARCH-STILL-OPEN')->assertDontSee('ARCH-OTHER-TENANT');
    $this->actingAs($owner)->get(route('history.order', $completed))
        ->assertOk()->assertSee('Job specifications')->assertSee('original.pdf');
    $this->actingAs($owner)->post(route('history.reorder', $completed))->assertRedirect();

    $orders = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->orderBy('id')->get();
    expect($orders)->toHaveCount(3)
        ->and($orders->last()->customer_id)->toBe($customer->id)
        ->and($orders->last()->status)->toBe(PrintOrderStatus::NewRequest)
        ->and($orders->last()->job_type)->toBe('flyers')
        ->and((int) $orders->last()->quantity)->toBe(25)
        ->and($orders->last()->files()->withoutGlobalScopes()->first()?->path)->not->toBe('shops/'.$shop->id.'/artwork/original.pdf')
        ->and(Customer::withoutGlobalScopes()->where('tenant_id', $shop->id)->whereKey($customer->id)->count())->toBe(1);
});

test('collection confirmation allows completion while preserving an outstanding balance', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = makeOrderArchiveOwner($shop);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::ReadyForCollection,
        'quoted_amount' => 100,
        'amount_paid' => 20,
        'payment_status' => 'partial',
    ]);

    $this->actingAs($owner)->post(route('orders.status', $order), [
        'status' => PrintOrderStatus::Completed->value,
        'collection_confirmed' => '1',
    ])->assertRedirect();

    expect($order->fresh()->status)->toBe(PrintOrderStatus::Completed)
        ->and((float) $order->fresh()->balanceDue())->toBe(80.0);
});

test('only an owner can reopen a closed order and the reopening is audited', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = makeOrderArchiveOwner($shop);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'status' => PrintOrderStatus::Completed]);

    $this->actingAs($assistant)->post(route('orders.reopen', $order))->assertForbidden();
    $this->actingAs($owner)->post(route('orders.reopen', $order), ['note' => 'Customer requested a correction'])->assertRedirect();

    expect($order->fresh()->status)->toBe(PrintOrderStatus::NewRequest)
        ->and(OrderStatusHistory::withoutGlobalScopes()->where('print_order_id', $order->id)->latest('id')->value('note'))
        ->toBe('Reopened by '.$owner->name.': Customer requested a correction');
});
