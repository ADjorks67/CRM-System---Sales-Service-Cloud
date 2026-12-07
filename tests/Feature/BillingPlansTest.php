<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function billingPlansOwner(): array
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return compact('shop', 'owner');
}

test('starter plan has no monthly order cap', function (): void {
    ['shop' => $shop] = billingPlansOwner();

    $branch = Branch::factory()->create(['tenant_id' => $shop->id]);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    PrintOrder::factory()->count(301)->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
    ]);

    expect(Plan::query()->where('code', 'starter')->value('monthly_order_limit'))->toBe(0);

    app(EntitlementService::class)->assertCanAcceptUpload($shop, 0);
});

test('billing page shows plain-language starter bullets without internal wording', function (): void {
    ['owner' => $owner] = billingPlansOwner();

    $this->actingAs($owner)
        ->get(route('billing.index'))
        ->assertOk()
        ->assertSee('GH₵ 60.00')
        ->assertSee('Unlimited orders')
        ->assertSee('Online order link and QR code')
        ->assertSee('Current plan')
        ->assertDontSee('orders/month')
        ->assertDontSee('staff seat')
        ->assertDontSee('branch limit')
        ->assertDontSee('public_orders')
        ->assertDontSee('manual_payments')
        ->assertDontSee('basic_dashboard')
        ->assertDontSee('Price not configured')
        ->assertDontSee('checkout disabled');
});

test('growth card shows coming soon without price when the flag is off', function (): void {
    config(['relata.growth_enabled' => false]);
    ['owner' => $owner] = billingPlansOwner();

    $this->actingAs($owner)
        ->get(route('billing.index'))
        ->assertOk()
        ->assertSee('Growth, coming soon')
        ->assertSee('For expanding shops: more branches and staff, quotations, invoices and advanced reports.')
        ->assertSee('Tell me when it')
        ->assertDontSee('GH₵ 300')
        ->assertDontSee('Price not configured')
        ->assertDontSee('checkout disabled');
});

test('growth interest is recorded once per company', function (): void {
    config(['relata.growth_enabled' => false]);
    ['shop' => $shop, 'owner' => $owner] = billingPlansOwner();

    $this->actingAs($owner)
        ->post(route('billing.growth-interest'))
        ->assertRedirect(route('billing.index'));

    $first = $shop->fresh()->growth_interest_at;
    expect($first)->not->toBeNull();

    $this->travel(1)->hour();
    $this->actingAs($owner)
        ->post(route('billing.growth-interest'))
        ->assertRedirect(route('billing.index'));

    expect($shop->fresh()->growth_interest_at->equalTo($first))->toBeTrue();
});

test('growth card shows full details when the flag is on', function (): void {
    config([
        'relata.growth_enabled' => true,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    ['owner' => $owner] = billingPlansOwner();

    $this->actingAs($owner)
        ->get(route('billing.index'))
        ->assertOk()
        ->assertSee('GH₵ 300.00')
        ->assertSee('Formal quotations and invoices')
        ->assertSee('Up to 10 branches')
        ->assertSee('Up to 25 staff with role-based access')
        ->assertDontSee('Growth, coming soon')
        ->assertDontSee('Tell me when it');
});
