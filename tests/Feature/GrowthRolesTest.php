<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.starter.price_ghs' => 60,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

function growthRolesShop(): array
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);

    return compact('shop', 'owner', 'plan');
}

test('starter cannot assign branch manager', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $starter = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $starter->id]);
    $role = Role::query()->where('slug', RoleSlug::BranchManager->value)->firstOrFail();

    $this->actingAs($owner)
        ->post(route('users.store'), [
            'name' => 'Manager',
            'email' => 'mgr@shop.test',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'role_id' => $role->id,
            'is_active' => '1',
        ])
        ->assertSessionHasErrors('role_id');
});

test('growth owner can assign designer with home branch', function (): void {
    ['shop' => $shop, 'owner' => $owner] = growthRolesShop();
    $branch = Branch::factory()->create(['tenant_id' => $shop->id, 'status' => 'live']);
    $role = Role::query()->where('slug', RoleSlug::Designer->value)->firstOrFail();

    $this->actingAs($owner)
        ->post(route('users.store'), [
            'name' => 'Designer',
            'email' => 'design@shop.test',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'role_id' => $role->id,
            'branch_id' => $branch->id,
            'is_active' => '1',
        ])
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', [
        'email' => 'design@shop.test',
        'branch_id' => $branch->id,
        'role_id' => $role->id,
    ]);
});

test('branch manager cannot see other branch orders', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'A']);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'B']);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchA->id,
    ]);
    $mine = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchA->id, 'reference' => 'RL-MINE']);
    $other = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchB->id, 'reference' => 'RL-OTHER']);

    $this->actingAs($manager)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('RL-MINE')
        ->assertDontSee('RL-OTHER');

    $this->actingAs($manager)
        ->get(route('orders.show', $other))
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('orders.show', $mine))
        ->assertOk();
});

test('growth staff limit is higher than starter assistant limit', function (): void {
    ['shop' => $shop, 'owner' => $owner] = growthRolesShop();
    $role = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    for ($i = 1; $i <= 3; $i++) {
        $this->actingAs($owner)
            ->post(route('users.store'), [
                'name' => "Staff {$i}",
                'email' => "staff{$i}@growth.test",
                'password' => 'Password1!',
                'password_confirmation' => 'Password1!',
                'role_id' => $role->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('users.index'));
    }

    expect(User::query()->where('company_id', $shop->id)->where('role_id', $role->id)->count())->toBe(3);
});

test('designer cannot open team or insights', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $designer = User::factory()->withRole(RoleSlug::Designer->value)->create(['company_id' => $shop->id]);

    $this->actingAs($designer)->get(route('team.index'))->assertForbidden();
    $this->actingAs($designer)->get(route('insights.index'))->assertForbidden();
    $this->actingAs($designer)->get(route('growth.design'))->assertOk();
});

test('cashier can open weekly payments and not team', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $branch = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true, 'status' => 'live']);
    $cashier = User::factory()->withRole(RoleSlug::Cashier->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);

    $this->actingAs($cashier)->get(route('growth.cashier.payments'))->assertOk()->assertSee('Recorded by me', false);
    $this->actingAs($cashier)->get(route('team.index'))->assertForbidden();
    $this->actingAs($cashier)->get(route('growth.design'))->assertForbidden();
});

test('branch manager cannot switch branches or move branch orders', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'A']);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'B']);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchA->id,
    ]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'branch_id' => $branchA->id]);

    $this->actingAs($manager)
        ->post(route('branches.switch'), ['branch_id' => $branchB->id])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('orders.transfer-branch', $order), ['branch_id' => $branchB->id])
        ->assertForbidden();
});

test('growth staff cannot open unassigned orders or the owner home dashboard', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $branch = Branch::factory()->create(['tenant_id' => $shop->id]);
    $designer = User::factory()->withRole(RoleSlug::Designer->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch->id,
        'assigned_to_user_id' => null,
    ]);

    $this->actingAs($designer)->get(route('orders.show', $order))->assertForbidden();
    $this->actingAs($designer)->get(route('today'))->assertRedirect(route('growth.design'));
    $this->actingAs($designer)->get(route('today.poll'))->assertForbidden();
});

test('cashier without a branch cannot view shop orders or production files', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $cashier = User::factory()->withRole(RoleSlug::Cashier->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($cashier)->get(route('orders.show', $order))->assertForbidden();
    $this->actingAs($cashier)->get(route('growth.cashier'))->assertForbidden();
    $this->actingAs($cashier)->get(route('invoices.index'))->assertForbidden();
});

test('branch manager cannot view another branch customer profile', function (): void {
    ['shop' => $shop] = growthRolesShop();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id]);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id]);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchA->id,
    ]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branchB->id,
    ]);

    $this->actingAs($manager)->get(route('customers.show', $order->customer_id))->assertNotFound();
    $this->actingAs($manager)->get(route('quotations.index'))->assertForbidden();
});
