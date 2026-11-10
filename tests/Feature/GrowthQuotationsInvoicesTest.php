<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Quotation;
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

test('starter is redirected away from quotations', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    $this->actingAs($owner)->get(route('quotations.index'))->assertRedirect(route('billing.index'));
});

test('growth shop can create quotation invoice and accept updates order price', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'quoted_amount' => null]);

    $this->actingAs($owner)
        ->post(route('quotations.store'), [
            'print_order_id' => $order->id,
            'total' => 175.5,
        ])
        ->assertRedirect();

    $quotation = Quotation::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect($quotation->reference)->toStartWith('QT-'.$shop->id.'-')
        ->and((float) $quotation->total)->toBe(175.5);

    $this->actingAs($owner)
        ->get(route('quotations.print', $quotation))
        ->assertOk()
        ->assertSee($quotation->reference);

    $this->actingAs($owner)
        ->post(route('quotations.accept', $quotation))
        ->assertRedirect();

    expect((float) $order->fresh()->quoted_amount)->toBe(175.5);

    $this->actingAs($owner)
        ->post(route('invoices.store'), [
            'quotation_id' => $quotation->id,
            'total' => 175.5,
        ])
        ->assertRedirect();

    $invoice = Invoice::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    expect($invoice->reference)->toStartWith('INV-'.$shop->id.'-');

    $this->actingAs($owner)
        ->get(route('invoices.print', $invoice))
        ->assertOk()
        ->assertSee($invoice->reference);
});
