<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

test('order show page has tabs summary and customer files section', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::NewRequest,
        'job_type' => 'flyers',
        'specifications' => ['color' => 'full_colour', 'sides' => 'single'],
    ]);

    OrderFile::factory()->fromCustomer()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'original_name' => 'customer-brief.pdf',
    ]);

    $this->actingAs($staff)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Next step', false)
        ->assertSee('Review and confirm', false)
        ->assertSee('Details', false)
        ->assertSee('Files', false)
        ->assertSee('Payments', false)
        ->assertSee('History', false)
        ->assertSee('Customer files', false)
        ->assertSee('customer-brief.pdf', false)
        ->assertSee('Full colour', false)
        ->assertSee('One side', false)
        ->assertSee('>Full colour<', false);
});

test('proofs tab hidden for non design jobs without proofs', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'photocopy',
    ]);

    $this->actingAs($staff)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertDontSee('id="tab-proofs"', false);
});
