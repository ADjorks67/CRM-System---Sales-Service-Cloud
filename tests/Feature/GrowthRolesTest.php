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

function growthShop(): array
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
    ['shop' => $shop, 'owner' => $owner] = growthShop();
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
    ['shop' => $shop] = growthShop();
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
    ['shop' => $shop, 'owner' => $owner] = growthShop();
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
