<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Blade;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('the icon component renders one shared stroke', function () {
    $html = Blade::render('<x-icon name="orders" />');

    expect($html)->toContain('viewBox="0 0 24 24"')
        ->and($html)->toContain('stroke="currentColor"')
        ->and($html)->toContain('stroke-width="1.75"')
        ->and($html)->toContain('stroke-linecap="round"')
        ->and($html)->toContain('stroke-linejoin="round"');
});

test('a stat card links to its list and formats money', function () {
    $html = Blade::render(<<<'BLADE'
        <x-stat-card
            label="Orders this week"
            :value="80000"
            format="currency"
            href="/orders"
            icon="package"
            caption="Confirmed order value"
        />
    BLADE);

    expect($html)->toContain('href="/orders"')
        ->and($html)->toContain('Orders this week')
        ->and($html)->toContain('$80,000.00')
        ->and($html)->toContain('stat-card-value');
});

test('a zero stat card shows zero and a hint link', function () {
    $html = Blade::render(<<<'BLADE'
        <x-stat-card
            label="Orders this week"
            :value="0"
            format="currency"
            href="/orders"
            hint="Create an order"
            hint-href="/orders/manual/create"
            icon="package"
            caption="Confirmed order value"
        />
    BLADE);

    expect($html)->toContain('>0<')
        ->and($html)->toContain('Create an order')
        ->and($html)->toContain('href="/orders/manual/create"')
        ->and($html)->not->toContain('$0');
});

test('a loading stat card shows a skeleton', function () {
    $html = Blade::render('<x-stat-card label="Orders this week" loading />');

    expect($html)->toContain('aria-busy="true"')
        ->and($html)->toContain('skeleton');
});

test('the current page is marked in the sidebar', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($user)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee('crm-nav-link is-active', false);
});
