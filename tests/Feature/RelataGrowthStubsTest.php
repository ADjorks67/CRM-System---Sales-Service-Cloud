<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Quotation;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use App\Services\Messaging\ControlledEmailService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('paystack webhook ignores when secret is not configured', function (): void {
    config(['services.paystack.secret_key' => '']);

    $this->postJson(route('webhooks.paystack'), ['event' => 'charge.success'])
        ->assertOk()
        ->assertJson(['status' => 'ignored']);
});

test('paystack webhook rejects invalid signature when configured', function (): void {
    config(['services.paystack.secret_key' => 'test-secret']);

    $this->postJson(route('webhooks.paystack'), ['event' => 'charge.success'], [
        'HTTP_X-PAYSTACK-SIGNATURE' => 'bad',
    ])->assertUnauthorized();
});

test('growth staff can create a quotation draft', function (): void {
    config(['relata.plans.growth.price_ghs' => 300, 'relata.plans.growth.checkout_enabled' => true]);
    app(PlanCatalog::class)->syncFromConfig();

    $company = Company::factory()->create();
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $growth = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $company->id,
        'plan_id' => $growth->id,
    ]);

    $customer = Customer::factory()->create(['tenant_id' => $company->id]);

    $this->actingAs($user)
        ->post(route('quotations.store'), ['customer_id' => $customer->id, 'total' => 250])
        ->assertRedirect();

    expect(Quotation::withoutGlobalScopes()->where('tenant_id', $company->id)->count())->toBe(1);
});

test('controlled email refuses shops without opt-in', function (): void {
    $company = Company::factory()->create(['settings' => []]);
    $service = app(ControlledEmailService::class);

    expect($service->canSend($company))->toBeFalse();
});

test('legal pages are public', function (): void {
    $this->get(route('legal.privacy'))->assertOk();
    $this->get(route('legal.terms'))->assertOk();
    $this->get(route('legal.data-requests'))->assertOk();
});
