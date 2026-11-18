<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerReminder;
use App\Models\OrderStatusHistory;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('owner can add and complete customer reminders and see them on today', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $customer = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'Ama']);

    $this->actingAs($owner)
        ->post(route('customers.reminders.store', $customer), [
            'message' => 'Call about balance',
            'due_at' => now('Africa/Accra')->subHour()->format('Y-m-d H:i:s'),
        ])
        ->assertRedirect();

    $reminder = CustomerReminder::withoutGlobalScopes()->first();
    expect($reminder)->not->toBeNull()
        ->and($reminder->message)->toBe('Call about balance');

    $this->actingAs($owner)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('Call about balance')
        ->assertSee('Ama');

    $this->actingAs($owner)
        ->post(route('customers.reminders.complete', $reminder))
        ->assertRedirect();

    expect($reminder->fresh()->completed_at)->not->toBeNull();
});

test('owner can merge duplicate customers and keep order history', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $keep = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'Keep Me']);
    $merge = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'Duplicate']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'customer_id' => $merge->id,
    ]);

    $this->actingAs($owner)
        ->post(route('customers.merge'), [
            'keep_id' => $keep->id,
            'merge_id' => $merge->id,
        ])
        ->assertRedirect(route('customers.show', $keep));

    expect(Customer::query()->whereKey($merge->id)->exists())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBe($keep->id);
});

test('starter history lists only completed orders for the active branch', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $main = Branch::factory()->create(['tenant_id' => $company->id, 'is_primary' => true, 'name' => 'Main']);
    $second = Branch::factory()->create(['tenant_id' => $company->id, 'is_primary' => false, 'name' => 'Second']);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $company->id]);
    $customer = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'Completed Customer']);
    $otherCustomer = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'No Completed Jobs']);

    $mainOrder = PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'branch_id' => $main->id,
        'customer_id' => $customer->id,
        'reference' => 'MAIN-COMPLETE-1',
        'status' => PrintOrderStatus::Completed,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'branch_id' => $second->id,
        'customer_id' => $customer->id,
        'reference' => 'SECOND-COMPLETE-1',
        'status' => PrintOrderStatus::Completed,
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'customer_id' => $otherCustomer->id,
        'reference' => 'STILL-ACTIVE-1',
        'status' => PrintOrderStatus::Production,
    ]);

    $this->actingAs($owner)
        ->withSession([BranchSwitchController::SESSION_KEY => $main->id])
        ->get(route('history.index'))
        ->assertOk()
        ->assertSee('Completed Customer')
        ->assertDontSee('No Completed Jobs');

    $this->actingAs($owner)
        ->withSession([BranchSwitchController::SESSION_KEY => $main->id])
        ->get(route('history.show', $customer))
        ->assertOk()
        ->assertSee('MAIN-COMPLETE-1')
        ->assertDontSee('SECOND-COMPLETE-1')
        ->assertDontSee('STILL-ACTIVE-1')
        ->assertSee(route('orders.show', $mainOrder), false);

    $this->actingAs($assistant)
        ->get(route('history.show', $customer))
        ->assertOk()
        ->assertSee('MAIN-COMPLETE-1')
        ->assertSee('SECOND-COMPLETE-1');
});

test('starter history hides other tenant customers and is unavailable on Growth', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $otherCompany = Company::factory()->create();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $company->id]);
    $otherCustomer = Customer::factory()->create(['tenant_id' => $otherCompany->id]);

    $this->actingAs($assistant)
        ->get(route('history.show', $otherCustomer))
        ->assertNotFound();

    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $company->id,
        'plan_id' => $plan->id,
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);

    $this->actingAs($owner)->get(route('history.index'))->assertForbidden();
});

test('staff can transfer an order between live branches with history', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $from = Branch::factory()->create([
        'tenant_id' => $company->id,
        'name' => 'Accra',
        'slug' => 'accra',
        'status' => 'live',
        'is_primary' => true,
    ]);
    $to = Branch::factory()->create([
        'tenant_id' => $company->id,
        'name' => 'Kumasi',
        'slug' => 'kumasi',
        'status' => 'live',
        'is_primary' => false,
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'branch_id' => $from->id,
    ]);

    $this->actingAs($owner)
        ->post(route('orders.transfer-branch', $order), [
            'branch_id' => $to->id,
        ])
        ->assertRedirect();

    expect($order->fresh()->branch_id)->toBe($to->id);

    $history = OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->latest('id')
        ->first();

    expect($history)->not->toBeNull()
        ->and($history->note)->toContain('Transferred from Accra to Kumasi');
});

test('starter owner sidebar includes users not growth team', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($company);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);

    $this->actingAs($owner)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('Users', false)
        ->assertSee(route('users.index'), false)
        ->assertDontSee(route('team.index'), false);
});

test('branch switcher filters orders list for starter shops', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $accra = Branch::factory()->create([
        'tenant_id' => $company->id,
        'name' => 'Accra Main',
        'slug' => 'accra-main',
        'status' => 'live',
        'is_primary' => true,
    ]);
    $kumasi = Branch::factory()->create([
        'tenant_id' => $company->id,
        'name' => 'Kumasi Desk',
        'slug' => 'kumasi-desk',
        'status' => 'live',
        'is_primary' => false,
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $accraOrder = PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'branch_id' => $accra->id,
        'reference' => 'ACC-1001',
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'branch_id' => $kumasi->id,
        'reference' => 'KSI-2002',
    ]);

    $this->actingAs($owner)
        ->post(route('branches.switch'), ['branch_id' => $accra->id])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('ACC-1001')
        ->assertDontSee('KSI-2002');

    expect($accraOrder->fresh()->branch_id)->toBe($accra->id);
});
