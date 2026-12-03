<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderFile;
use App\Models\OrderPayment;
use App\Models\OrderReceipt;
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
        ->assertSee('Review and confirm', false)
        ->assertSee('Agreed details', false)
        ->assertSee('Activity', false)
        ->assertSee('Files', false)
        ->assertDontSee('id="tab-payments"', false)
        ->assertDontSee('id="tab-history"', false)
        ->assertSee('Payment summary', false)
        ->assertSee('View payments', false)
        ->assertSee(route('payments.index', ['order' => $order->id]), false)
        ->assertSee(route('payments.record.order', $order), false)
        ->assertSee('Customer files', false)
        ->assertSee('customer-brief.pdf', false)
        ->assertSee('Full colour', false)
        ->assertSee('One side', false)
        ->assertDontSee('Customer name</label>', false);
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

test('order page has no payments tab and the summary links to the filtered payments view', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    $response = $this->actingAs($staff)->get(route('orders.show', $order));

    $response->assertOk()
        ->assertDontSee('id="tab-payments"', false)
        ->assertDontSee('id="panel-payments"', false)
        ->assertSee('Payment summary', false)
        ->assertSee('View payments', false)
        ->assertSee(route('payments.index', ['order' => $order->id]), false);
});

test('fully paid order shows one paid pill, receipt buttons and no record payment button', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'payment_status' => 'paid',
    ]);
    OrderReceipt::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'receipt_number' => 'RC-0042',
    ]);

    $this->actingAs($staff)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Paid in full')
        ->assertSee('RC-0042')
        ->assertSee(route('orders.receipts.show', $order), false)
        ->assertSee(route('orders.receipts.pdf', $order), false)
        ->assertDontSee(route('payments.record.order', $order), false);
});

test('payments workspace filtered by order lists its payments with reverse and receipt access', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $staff = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 100]);
    $otherOrder = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => 50]);

    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 40,
        'reference' => 'ORDER-A-PAY',
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $otherOrder->id,
        'amount' => 50,
        'reference' => 'ORDER-B-PAY',
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);
    OrderReceipt::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'receipt_number' => 'RC-0007',
    ]);

    $this->actingAs($staff)
        ->get(route('payments.index', ['order' => $order->id]))
        ->assertOk()
        ->assertSee('Payments for order', false)
        ->assertSee('ORDER-A-PAY')
        ->assertSee('RC-0007')
        ->assertSee(route('orders.receipts.show', $order), false)
        ->assertSee('Reverse this payment')
        ->assertDontSee('ORDER-B-PAY');
});

test('payments workspace order filter respects branch and tenant scope', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'status' => 'live']);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id, 'status' => 'live']);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchA->id,
    ]);
    $orderB = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branchB->id,
    ]);
    $otherShop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($otherShop);
    $foreignOrder = PrintOrder::factory()->create(['tenant_id' => $otherShop->id]);

    $this->actingAs($manager)
        ->get(route('payments.index', ['order' => $orderB->id]))
        ->assertNotFound();

    $this->actingAs($manager)
        ->get(route('payments.index', ['order' => $foreignOrder->id]))
        ->assertNotFound();
});
