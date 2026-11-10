<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Orders\OrderWorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('production is blocked when shop requires proof approval and none is approved', function (): void {
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'settings' => ['require_proof_approval_before_production' => true],
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'payment_status' => 'paid',
    ]);
    OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'status' => 'pending',
    ]);

    expect(fn () => app(OrderWorkflowService::class)->transition($order, PrintOrderStatus::Production, $owner))
        ->toThrow(ValidationException::class);
});

test('production proceeds when a proof is approved', function (): void {
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'settings' => ['require_proof_approval_before_production' => true],
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'payment_status' => 'paid',
    ]);
    OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'status' => 'approved',
    ]);

    app(OrderWorkflowService::class)->transition($order, PrintOrderStatus::Production, $owner);

    expect($order->fresh()->status)->toBe(PrintOrderStatus::Production);
});
