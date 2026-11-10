<?php

use App\Models\Plan;
use App\Services\Entitlements\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('plan catalog syncs growth with ten included branches', function (): void {
    config([
        'relata.plans.growth.branch_limit' => 10,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);

    app(PlanCatalog::class)->syncFromConfig();

    $growth = Plan::query()->where('code', 'growth')->firstOrFail();

    expect($growth->branch_limit)->toBe(10)
        ->and((float) $growth->price_ghs)->toBe(300.0)
        ->and($growth->checkout_enabled)->toBeTrue();
});

test('growth checkout stays unavailable when price is empty', function (): void {
    config([
        'relata.plans.growth.price_ghs' => '',
        'relata.plans.growth.checkout_enabled' => true,
        'relata.plans.growth.branch_limit' => 10,
    ]);

    $catalog = app(PlanCatalog::class);
    $catalog->syncFromConfig();

    expect($catalog->growthAvailable())->toBeFalse();

    $growth = Plan::query()->where('code', 'growth')->firstOrFail();
    expect($growth->checkout_enabled)->toBeFalse()
        ->and((float) $growth->price_ghs)->toBe(0.0);
});

test('growth per-branch allowance config is present for designers and production', function (): void {
    expect(config('relata.growth.per_branch.allowances.designer'))->toBe(5)
        ->and(config('relata.growth.per_branch.allowances.production'))->toBe(5)
        ->and(config('relata.growth.per_branch.extra_prices_ghs.designer'))->toBe(20)
        ->and(config('relata.growth.per_branch.extra_prices_ghs.production'))->toBe(20)
        ->and(config('relata.growth.extra_branch_price_ghs'))->toBe(30);
});
