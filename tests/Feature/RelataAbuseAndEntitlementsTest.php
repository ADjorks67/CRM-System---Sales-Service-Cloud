<?php

use App\Models\BlockedPhone;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Entitlements\EntitlementService;
use App\Support\Phone;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

test('blocked phone cannot submit a public order', function (): void {
    $shop = Company::factory()->create(['slug' => 'block-shop', 'setup_completed' => true]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    BlockedPhone::query()->create([
        'tenant_id' => $shop->id,
        'phone_normalized' => Phone::normalizeGhana('0249998877'),
        'reason' => 'abuse',
    ]);

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Blocked',
        'phone' => '0249998877',
        'job_type' => 'photocopy',
        'quantity' => 1,
        'specifications' => [
            'pages' => 5,
            'copies' => 1,
            'size' => 'a4',
            'color' => 'black_white',
            'sides' => 'single',
        ],
        'consent' => '1',
    ])->assertSessionHasErrors('phone');
});

test('entitlement blocks branch create past plan limit', function (): void {
    $shop = Company::factory()->create();

    // Starter capacity is 1 included + 2 extras (RL-BRN-012).
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true, 'name' => 'Main']);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => false, 'name' => 'Two']);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => false, 'name' => 'Three']);

    $plan = Plan::query()->create([
        'code' => 'tiny',
        'name' => 'Tiny',
        'tier' => 'starter',
        'branch_limit' => 1,
        'storage_limit_gb' => 1,
        'monthly_order_limit' => 10,
        'price_ghs' => 0,
        'is_active' => true,
    ]);

    Subscription::query()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'extra_branches' => 2,
    ]);

    expect(fn () => app(EntitlementService::class)->assertCanCreateBranch($shop))
        ->toThrow(ValidationException::class);
});

test('registration creates a pending starter subscription without activating entitlements', function (): void {
    $this->post(route('register.shop.store'), [
        'shop_name' => 'New Press',
        'name' => 'Owner',
        'email' => 'owner@example.com',
        'phone' => '0241112233',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'plan_code' => 'starter',
        'consent' => '1',
    ])->assertRedirect(route('verification.notice'));

    $company = Company::query()->where('name', 'New Press')->first();
    expect($company)->not->toBeNull()
        ->and($company->subscription)->not->toBeNull()
        ->and($company->subscription->plan->code)->toBe('starter')
        ->and($company->subscription->status)->toBe('pending')
        ->and($company->subscription->status)->not->toBe('active');
});
