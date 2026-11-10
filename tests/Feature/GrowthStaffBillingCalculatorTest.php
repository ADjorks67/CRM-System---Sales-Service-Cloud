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
        'relata.plans.growth.branch_limit' => 10,
        'relata.growth.per_branch.allowances.designer' => 5,
        'relata.growth.per_branch.extra_prices_ghs.designer' => 20,
        'relata.growth.per_branch.allowances.production' => 5,
        'relata.growth.per_branch.extra_prices_ghs.production' => 20,
        'relata.growth.extra_branch_price_ghs' => 30,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

test('per-branch designer extras do not pool unused allowances', function (): void {
    $shop = Company::factory()->create();
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    $designerRole = Role::query()->where('slug', RoleSlug::Designer->value)->firstOrFail();

    $accra = Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id, 'name' => 'Accra', 'slug' => 'accra', 'status' => 'live', 'is_primary' => true, 'activated_at' => now(),
    ]);
    $kumasi = Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id, 'name' => 'Kumasi', 'slug' => 'kumasi', 'status' => 'live', 'is_primary' => false, 'activated_at' => now(),
    ]);
    $takoradi = Branch::withoutGlobalScopes()->create([
        'tenant_id' => $shop->id, 'name' => 'Takoradi', 'slug' => 'takoradi', 'status' => 'live', 'is_primary' => false, 'activated_at' => now(),
    ]);

    foreach ([[$accra, 6], [$kumasi, 5], [$takoradi, 7]] as [$branch, $count]) {
        for ($i = 0; $i < $count; $i++) {
            $user = User::factory()->withRole(RoleSlug::Designer->value)->create([
                'company_id' => $shop->id,
                'branch_id' => $branch->id,
            ]);
            StaffBranchAssignment::query()->create([
                'tenant_id' => $shop->id,
                'user_id' => $user->id,
                'branch_id' => $branch->id,
                'role_id' => $designerRole->id,
                'is_active' => true,
                'activated_at' => now(),
            ]);
        }
    }

    $summary = app(GrowthStaffBillingCalculator::class)->summarize($shop);
    $designerRows = collect($summary['rows'])->where('role_slug', 'designer')->keyBy('branch_name');

    expect($designerRows['Accra']['chargeable'])->toBe(1)
        ->and($designerRows['Accra']['monthly_ghs'])->toBe(20.0)
        ->and($designerRows['Kumasi']['chargeable'])->toBe(0)
        ->and($designerRows['Takoradi']['chargeable'])->toBe(2)
        ->and($designerRows['Takoradi']['monthly_ghs'])->toBe(40.0)
        ->and($summary['extra_staff_monthly_ghs'])->toBe(60.0);
});
