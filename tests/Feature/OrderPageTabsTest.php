<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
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
        ->assertDontSee('id="tab-payments"', false)
        ->assertDontSee('id="tab-history"', false)
        ->assertSee('Production progress', false)
        ->assertSee('Payment status summary', false)
        ->assertSee(route('payments.record.order', $order), false)
        ->assertSee('Customer files', false)
        ->assertSee('customer-brief.pdf', false)
        ->assertSee('Full colour', false)
        ->assertSee('One side', false)
        ->assertSee('>Full colour<', false);
});

test('orders workflow filters keep the same records and references open their order', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $design = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'reference' => 'DESIGN-ORDER-1',
        'job_type' => 'design',
        'status' => PrintOrderStatus::AwaitingApproval,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'reference' => 'PRODUCTION-ORDER-1',
        'status' => PrintOrderStatus::Production,
    ]);

    $this->actingAs($staff)
        ->get(route('orders.index', ['workflow' => 'design']))
        ->assertOk()
        ->assertSee('DESIGN-ORDER-1')
        ->assertDontSee('PRODUCTION-ORDER-1')
        ->assertSee(route('orders.show', $design), false);
});

test('orders search by customer id returns that customers linked orders', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);
    $firstOrder = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'reference' => 'CUSTOMER-ID-ORDER-1',
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'reference' => 'CUSTOMER-ID-ORDER-2',
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'reference' => 'OTHER-CUSTOMER-ORDER',
    ]);

    $this->actingAs($staff)
        ->get(route('orders.index', ['q' => (string) $customer->id]))
        ->assertOk()
        ->assertSee('CUSTOMER-ID-ORDER-1')
        ->assertSee('CUSTOMER-ID-ORDER-2')
        ->assertDontSee('OTHER-CUSTOMER-ORDER')
        ->assertSee(route('orders.show', $firstOrder), false);
});

test('orders workflow views separate each active production stage', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $references = [];
    foreach ([
        'new' => ['WF-NEW', PrintOrderStatus::NewRequest],
        'active' => ['WF-ACTIVE', PrintOrderStatus::Confirmed],
        'design' => ['WF-DESIGN', PrintOrderStatus::AwaitingApproval],
        'production' => ['WF-PRODUCTION', PrintOrderStatus::Production],
        'ready' => ['WF-READY', PrintOrderStatus::ReadyForCollection],
    ] as $workflow => [$reference, $status]) {
        $references[$workflow] = $reference;
        PrintOrder::factory()->create([
            'tenant_id' => $shop->id,
            'reference' => $reference,
            'status' => $status,
            'job_type' => $workflow === 'design' ? 'design' : 'flyers',
        ]);
    }

    foreach ($references as $workflow => $reference) {
        $response = $this->actingAs($staff)
            ->get(route('orders.index', ['workflow' => $workflow]))
            ->assertOk()
            ->assertSee($reference);

        foreach ($references as $otherWorkflow => $otherReference) {
            if ($otherWorkflow !== $workflow) {
                $response->assertDontSee($otherReference);
            }
        }
    }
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
