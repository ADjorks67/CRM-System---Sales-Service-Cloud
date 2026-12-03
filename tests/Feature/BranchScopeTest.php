<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Tests\TestCase;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($this->shop);

    $this->branchA = Branch::factory()->create([
        'tenant_id' => $this->shop->id,
        'name' => 'Main Branch',
        'is_primary' => true,
        'status' => 'live',
    ]);
    $this->branchB = Branch::factory()->create([
        'tenant_id' => $this->shop->id,
        'name' => 'East Branch',
        'is_primary' => false,
        'status' => 'live',
    ]);
    $this->branchC = Branch::factory()->create([
        'tenant_id' => $this->shop->id,
        'name' => 'West Branch',
        'is_primary' => false,
        'status' => 'live',
    ]);

    $this->owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $this->shop->id,
    ]);
});

function switchBranch(TestCase $test, User $user, ?int $branchId): void
{
    $test->actingAs($user)
        ->post(route('branches.switch'), ['branch_id' => $branchId]);
}

test('today dashboard counts only the selected branch', function () {
    foreach ([$this->branchA, $this->branchB, $this->branchC] as $index => $branch) {
        PrintOrder::factory()->create([
            'tenant_id' => $this->shop->id,
            'branch_id' => $branch->id,
            'reference' => 'RL-TODAY'.($index + 1),
            'status' => PrintOrderStatus::NewRequest,
            'requested_deadline_at' => now(),
            'quoted_amount' => 100 * ($index + 1),
            'amount_paid' => 10 * ($index + 1),
        ]);
    }

    switchBranch($this, $this->owner, $this->branchA->id);

    $this->actingAs($this->owner)
        ->get(route('today'))
        ->assertOk()
        ->assertViewHas('dueToday', 1)
        ->assertViewHas('newRequestCount', 1)
        ->assertViewHas('money', fn (array $money) => $money['received'] === 10.0
            && $money['quoted'] === 100.0
            && $money['outstanding'] === 90.0);
});

test('today dashboard is consolidated when all branches is selected', function () {
    foreach ([$this->branchA, $this->branchB] as $index => $branch) {
        PrintOrder::factory()->create([
            'tenant_id' => $this->shop->id,
            'branch_id' => $branch->id,
            'status' => PrintOrderStatus::NewRequest,
            'requested_deadline_at' => now(),
        ]);
    }

    switchBranch($this, $this->owner, null);

    $this->actingAs($this->owner)
        ->get(route('today'))
        ->assertOk()
        ->assertViewHas('dueToday', 2)
        ->assertViewHas('newRequestCount', 2);
});

test('insights respect the selected branch and consolidate on all branches', function () {
    foreach ([$this->branchA, $this->branchB, $this->branchC] as $branch) {
        PrintOrder::factory()->create([
            'tenant_id' => $this->shop->id,
            'branch_id' => $branch->id,
            'quoted_amount' => 100,
            'amount_paid' => 0,
        ]);
    }

    OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => PrintOrder::factory()->create([
            'tenant_id' => $this->shop->id,
            'branch_id' => $this->branchA->id,
        ])->id,
        'amount' => 40,
        'recording_status' => PaymentRecordingStatus::Confirmed,
        'paid_at' => now(),
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => PrintOrder::factory()->create([
            'tenant_id' => $this->shop->id,
            'branch_id' => $this->branchB->id,
        ])->id,
        'amount' => 60,
        'recording_status' => PaymentRecordingStatus::Confirmed,
        'paid_at' => now(),
    ]);

    switchBranch($this, $this->owner, $this->branchA->id);

    $this->actingAs($this->owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertViewHas('insights', function (array $insights): bool {
            return $insights['orders_received'] === 2
                && $insights['money_collected'] === 40.0
                && $insights['by_payment_method']->sum() === 1;
        });

    switchBranch($this, $this->owner, null);

    $this->actingAs($this->owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertViewHas('insights', function (array $insights): bool {
            return $insights['orders_received'] === 5
                && $insights['money_collected'] === 100.0;
        });
});

test('weekly report follows the selected branch', function () {
    foreach ([$this->branchA, $this->branchB] as $branch) {
        PrintOrder::factory()->create([
            'tenant_id' => $this->shop->id,
            'branch_id' => $branch->id,
        ]);
    }

    switchBranch($this, $this->owner, $this->branchB->id);

    $this->actingAs($this->owner)
        ->get(route('insights.weekly'))
        ->assertOk()
        ->assertViewHas('insights', fn (array $insights) => $insights['orders_received'] === 1)
        ->assertViewHas('reportBranch', fn ($branch) => $branch?->id === $this->branchB->id)
        ->assertSee('East Branch');
});

test('orders list respects the selected branch', function () {
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
        'reference' => 'RL-BRNCHA',
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
        'reference' => 'RL-BRNCHB',
    ]);

    switchBranch($this, $this->owner, $this->branchA->id);

    $this->actingAs($this->owner)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('RL-BRNCHA')
        ->assertDontSee('RL-BRNCHB')
        ->assertViewHas('orders', fn ($orders) => $orders->total() === 1);
});

test('customers list shows only customers with orders in the selected branch', function () {
    $customerBoth = Customer::factory()->create(['tenant_id' => $this->shop->id, 'name' => 'Ama Both']);
    $customerBOnly = Customer::factory()->create(['tenant_id' => $this->shop->id, 'name' => 'Kofi BranchB']);

    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
        'customer_id' => $customerBoth->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
        'customer_id' => $customerBoth->id,
        'quoted_amount' => 50,
        'amount_paid' => 0,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
        'customer_id' => $customerBOnly->id,
    ]);

    switchBranch($this, $this->owner, $this->branchA->id);

    $this->actingAs($this->owner)
        ->get(route('customers.index'))
        ->assertOk()
        ->assertSee('Ama Both')
        ->assertDontSee('Kofi BranchB')
        ->assertViewHas('customers', function ($customers) use ($customerBoth): bool {
            if ($customers->total() !== 1) {
                return false;
            }
            $row = $customers->getCollection()->firstWhere('id', $customerBoth->id);

            return $row !== null && (float) $row->balance_due === 100.0;
        });
});

test('payments are scoped through their order branch', function () {
    $orderA = PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
    ]);
    $orderB = PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
    ]);

    OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => $orderA->id,
        'amount' => 30,
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => $orderB->id,
        'amount' => 70,
        'recording_status' => PaymentRecordingStatus::Recorded,
    ]);

    switchBranch($this, $this->owner, $this->branchA->id);

    $this->actingAs($this->owner)
        ->get(route('payments.index', ['status' => 'confirmed']))
        ->assertOk()
        ->assertViewHas('payments', fn ($payments) => $payments->total() === 1)
        ->assertSee('30.00');

    switchBranch($this, $this->owner, null);

    $this->actingAs($this->owner)
        ->get(route('payments.index', ['status' => 'confirmed']))
        ->assertOk()
        ->assertViewHas('payments', fn ($payments) => $payments->total() === 2);
});

test('history respects the selected branch', function () {
    $customerA = Customer::factory()->create(['tenant_id' => $this->shop->id, 'name' => 'History Alpha']);
    $customerB = Customer::factory()->create(['tenant_id' => $this->shop->id, 'name' => 'History Beta']);

    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
        'customer_id' => $customerA->id,
        'status' => PrintOrderStatus::Completed,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
        'customer_id' => $customerB->id,
        'status' => PrintOrderStatus::Completed,
    ]);

    switchBranch($this, $this->owner, $this->branchA->id);

    $this->actingAs($this->owner)
        ->get(route('history.index'))
        ->assertOk()
        ->assertSee('History Alpha')
        ->assertDontSee('History Beta');
});

test('orders and payments with an invalid branch are reported as unassigned', function () {
    $otherShop = Company::factory()->create();
    $foreignBranch = Branch::factory()->create(['tenant_id' => $otherShop->id]);

    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $foreignBranch->id,
        'quoted_amount' => 500,
        'amount_paid' => 0,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
    ]);

    $this->actingAs($this->owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertViewHas('insights', function (array $insights): bool {
            return $insights['orders_received'] === 1
                && $insights['unassigned_orders'] === 1
                && $insights['unassigned_payments'] === 0;
        })
        ->assertSee('Unassigned');
});

test('branch manager cannot reach another branch by changing request parameters', function () {
    Subscription::query()->where('tenant_id', $this->shop->id)->delete();
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $this->shop->id,
        'plan_id' => $plan->id,
    ]);

    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
    ]);

    $orderA = PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
        'reference' => 'RL-MGR-A',
    ]);
    $orderB = PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
        'reference' => 'RL-MGR-B',
    ]);

    $this->actingAs($manager)
        ->post(route('branches.switch'), ['branch_id' => $this->branchB->id])
        ->assertForbidden();

    $this->actingAs($manager)
        ->withSession([BranchSwitchController::SESSION_KEY => $this->branchB->id])
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('RL-MGR-A')
        ->assertDontSee('RL-MGR-B');

    $this->actingAs($manager)
        ->get(route('orders.show', $orderB))
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertViewHas('insights', fn (array $insights) => $insights['orders_received'] === 1);
});

test('insights never leak another tenant', function () {
    $otherShop = Company::factory()->create();
    PrintOrder::factory()->create(['tenant_id' => $otherShop->id]);
    PrintOrder::factory()->create([
        'tenant_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
    ]);

    $this->actingAs($this->owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertViewHas('insights', fn (array $insights) => $insights['orders_received'] === 1);
});
