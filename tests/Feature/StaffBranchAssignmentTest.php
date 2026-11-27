<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Role;
use App\Models\StaffBranchAssignment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\GrowthStaffBillingCalculator;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

test('designer assigned to two branches counts toward each branch allowance', function (): void {
    $shop = Company::factory()->create();
    $role = Role::query()->where('slug', RoleSlug::Designer->value)->firstOrFail();
    $user = User::factory()->withRole(RoleSlug::Designer->value)->create(['company_id' => $shop->id]);

    $a = Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id, 'name' => 'A', 'slug' => 'a', 'status' => 'live', 'is_primary' => true, 'activated_at' => now(),
    ]);
    $b = Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id, 'name' => 'B', 'slug' => 'b', 'status' => 'live', 'is_primary' => false, 'activated_at' => now(),
    ]);

    StaffBranchAssignment::query()->create([
        'tenant_id' => $shop->id, 'user_id' => $user->id, 'branch_id' => $a->id, 'role_id' => $role->id, 'is_active' => true, 'activated_at' => now(),
    ]);
    StaffBranchAssignment::query()->create([
        'tenant_id' => $shop->id, 'user_id' => $user->id, 'branch_id' => $b->id, 'role_id' => $role->id, 'is_active' => true, 'activated_at' => now(),
    ]);

    $calc = app(GrowthStaffBillingCalculator::class);

    expect($calc->chargeableCountForBranchRole($shop, $a->id, 'designer'))->toBe(0)
        ->and($calc->chargeableCountForBranchRole($shop, $b->id, 'designer'))->toBe(0)
        ->and(StaffBranchAssignment::query()->where('user_id', $user->id)->active()->count())->toBe(2);
});

test('deactivating an assignment stops future billing counts without deleting history', function (): void {
    $shop = Company::factory()->create();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => Plan::query()->where('code', 'growth')->firstOrFail()->id,
    ]);
    $role = Role::query()->where('slug', RoleSlug::Designer->value)->firstOrFail();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $user = User::factory()->withRole(RoleSlug::Designer->value)->create(['company_id' => $shop->id]);
    $branch = Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id, 'name' => 'Main', 'slug' => 'main', 'status' => 'live', 'is_primary' => true, 'activated_at' => now(),
    ]);

    $assignment = StaffBranchAssignment::query()->create([
        'tenant_id' => $shop->id,
        'user_id' => $user->id,
        'branch_id' => $branch->id,
        'role_id' => $role->id,
        'is_active' => true,
        'activated_at' => now(),
    ]);

    $this->actingAs($owner)
        ->post(route('team.assignments.deactivate', $assignment))
        ->assertRedirect();

    expect($assignment->fresh()->is_active)->toBeFalse()
        ->and($assignment->fresh()->deactivated_at)->not->toBeNull()
        ->and(StaffBranchAssignment::query()->whereKey($assignment->id)->exists())->toBeTrue()
        ->and(app(GrowthStaffBillingCalculator::class)->chargeableCountForBranchRole($shop, $branch->id, 'designer'))->toBe(0);
});
