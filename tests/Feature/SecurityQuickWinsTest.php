<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function s1StarterShop(): array
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

function s1GrowthShop(): array
{
    config([
        'relata.plans.starter.price_ghs' => 60,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();

    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);

    return [$shop, $owner];
}

test('security headers are present on public and staff pages', function (): void {
    [$shop, $owner] = s1StarterShop();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'tracking_token' => 's1-track-token',
    ]);

    $public = $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 's1-track-token']));
    $public->assertOk();
    foreach (['X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Permissions-Policy'] as $header) {
        expect($public->headers->get($header))->not->toBeNull();
    }
    expect($public->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($public->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($public->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($public->headers->get('Permissions-Policy'))->toContain('microphone=(self)')
        ->and($public->headers->get('Permissions-Policy'))->toContain('camera=()')
        ->and($public->headers->get('Content-Security-Policy-Report-Only'))->toContain("default-src 'self'")
        ->and($public->headers->get('Content-Security-Policy-Report-Only'))->toContain("frame-ancestors 'none'");

    $staff = $this->actingAs($owner)->get(route('orders.show', $order));
    $staff->assertOk();
    expect($staff->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($staff->headers->get('Content-Security-Policy-Report-Only'))->toContain('report-uri');
});

test('tracking pages send no-store and noindex headers', function (): void {
    [$shop] = s1StarterShop();
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'tracking_token' => 's1-no-store',
    ]);

    $response = $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => 's1-no-store']));

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex');
});

test('csp report endpoint accepts and logs violation reports', function (): void {
    Log::spy();

    $this->postJson(route('csp.report'), [
        'csp-report' => [
            'document-uri' => 'https://example.test/order/shop/track/abc',
            'violated-directive' => 'img-src',
            'blocked-uri' => 'https://tracker.example/pixel.png',
        ],
    ])->assertNoContent();

    Log::shouldHaveReceived('info')->with('CSP violation reported', Mockery::type('array'));
});

test('breached passwords are rejected and the check fails open', function (): void {
    [$shop, $owner] = s1StarterShop();
    $role = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    $payload = [
        'name' => 'New Staff',
        'email' => 'staff@s1.test',
        'password' => 'PwnedPass1',
        'password_confirmation' => 'PwnedPass1',
        'role_id' => $role->id,
        'is_active' => '1',
    ];

    $this->app->instance(UncompromisedVerifier::class, new class implements UncompromisedVerifier
    {
        public function verify($data)
        {
            return false;
        }
    });

    $this->actingAs($owner)
        ->post(route('users.store'), $payload)
        ->assertSessionHasErrors('password');

    // Fail-open: when the breach API is unreachable the verifier reports the
    // password as fine and the request goes through.
    $this->app->instance(UncompromisedVerifier::class, new class implements UncompromisedVerifier
    {
        public function verify($data)
        {
            return true;
        }
    });

    $this->actingAs($owner)
        ->post(route('users.store'), [...$payload, 'email' => 'staff2@s1.test'])
        ->assertRedirect(route('users.index'));
});

test('staff roles cannot export or anonymize gdpr data', function (): void {
    [$shop] = s1GrowthShop();
    $branch = Branch::factory()->create(['tenant_id' => $shop->id]);
    $cashier = User::factory()->withRole(RoleSlug::Cashier->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($cashier)->get(route('gdpr.index'))->assertForbidden();
    $this->actingAs($cashier)->post(route('gdpr.export'), [
        'subject_type' => 'customer',
        'subject_id' => $customer->id,
    ])->assertForbidden();
    $this->actingAs($cashier)->post(route('gdpr.anonymize'), [
        'subject_type' => 'customer',
        'subject_id' => $customer->id,
        'confirmation' => 'ANONYMIZE',
    ])->assertForbidden();
});

test('assistant can export but not anonymize and anonymize needs typed confirmation', function (): void {
    [$shop] = s1GrowthShop();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);

    $this->actingAs($assistant)->get(route('gdpr.index'))->assertOk();
    $this->actingAs($assistant)->post(route('gdpr.export'), [
        'subject_type' => 'customer',
        'subject_id' => $customer->id,
    ])->assertOk();
    $this->actingAs($assistant)->post(route('gdpr.anonymize'), [
        'subject_type' => 'customer',
        'subject_id' => $customer->id,
        'confirmation' => 'ANONYMIZE',
    ])->assertForbidden();

    $this->actingAs($owner)->post(route('gdpr.anonymize'), [
        'subject_type' => 'customer',
        'subject_id' => $customer->id,
    ])->assertSessionHasErrors('confirmation');

    $this->actingAs($owner)->post(route('gdpr.anonymize'), [
        'subject_type' => 'customer',
        'subject_id' => $customer->id,
        'confirmation' => 'yes',
    ])->assertSessionHasErrors('confirmation');
});

test('cross tenant branch and customer ids are rejected', function (): void {
    [$shop, $owner] = s1StarterShop();
    $otherShop = Company::factory()->create();
    $foreignBranch = Branch::factory()->create(['tenant_id' => $otherShop->id]);

    $this->actingAs($owner)->post(route('orders.manual.store'), [
        'name' => 'Walk In',
        'phone' => '0244000000',
        'what_they_want' => '500 flyers',
        'branch_id' => $foreignBranch->id,
    ])->assertSessionHasErrors('branch_id');

    $role = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();
    $this->actingAs($owner)->post(route('users.store'), [
        'name' => 'Staff',
        'email' => 'x@s1.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'role_id' => $role->id,
        'branch_id' => $foreignBranch->id,
        'is_active' => '1',
    ])->assertSessionHasErrors('branch_id');
});

test('growth controllers reject cross tenant customer and order ids', function (): void {
    [$shop, $owner] = s1GrowthShop();
    $otherShop = Company::factory()->create();
    $foreignCustomer = Customer::factory()->create(['tenant_id' => $otherShop->id]);
    $foreignOrder = PrintOrder::factory()->create(['tenant_id' => $otherShop->id]);

    $this->actingAs($owner)->post(route('quotations.store'), [
        'customer_id' => $foreignCustomer->id,
        'total' => 100,
    ])->assertSessionHasErrors('customer_id');

    $this->actingAs($owner)->post(route('quotations.store'), [
        'print_order_id' => $foreignOrder->id,
        'total' => 100,
    ])->assertSessionHasErrors('print_order_id');

    $this->actingAs($owner)->post(route('invoices.store'), [
        'print_order_id' => $foreignOrder->id,
        'total' => 100,
    ])->assertSessionHasErrors('print_order_id');
});

test('growth roles cannot override deposits or assign across tenants', function (): void {
    [$shop, $owner] = s1GrowthShop();
    $branch = Branch::factory()->create(['tenant_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);

    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);
    $cashier = User::factory()->withRole(RoleSlug::Cashier->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);

    foreach ([$assistant, $manager, $cashier] as $staff) {
        $this->actingAs($staff)
            ->post(route('orders.deposit-override', $order), ['deposit_override_percent' => 5])
            ->assertForbidden();
    }

    $otherShop = Company::factory()->create();
    $foreignUser = User::factory()->create(['company_id' => $otherShop->id]);
    $this->actingAs($owner)
        ->post(route('orders.assign', $order), ['assigned_to_user_id' => $foreignUser->id])
        ->assertForbidden();

    $foreignBranch = Branch::factory()->create(['tenant_id' => $otherShop->id]);
    $this->actingAs($owner)
        ->post(route('orders.transfer-branch', $order), ['branch_id' => $foreignBranch->id])
        ->assertSessionHasErrors('branch_id');
});

test('starter user opening a growth url is sent to billing instead of data', function (): void {
    [$shop, $owner] = s1StarterShop();

    $this->actingAs($owner)
        ->get(route('quotations.index'))
        ->assertRedirect(route('billing.index'));
});

test('error pages show friendly text without technical details', function (): void {
    $this->get('/definitely-not-a-real-page')
        ->assertNotFound()
        ->assertSee('find that page', false)
        ->assertDontSee('Stack trace');

    [, $owner] = s1StarterShop();
    $this->actingAs($owner)->get('/orders/999999')->assertNotFound();
});
