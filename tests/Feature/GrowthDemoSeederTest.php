<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\GrowthDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('growth demo seeder runs twice without duplicating data', function (): void {
    (new GrowthDemoSeeder)->run();
    (new GrowthDemoSeeder)->run();

    $company = Company::query()->where('slug', 'growth-demo')->sole();

    expect(Company::query()->where('slug', 'growth-demo')->count())->toBe(1)
        ->and(User::query()->whereIn('email', [
            'growth-owner@demo.test',
            'growth-manager@demo.test',
            'growth-cashier@demo.test',
            'growth-designer@demo.test',
            'growth-production@demo.test',
        ])->count())->toBe(5)
        ->and(Branch::withoutGlobalScopes()->where('tenant_id', $company->id)->count())->toBe(2)
        ->and(Customer::withoutGlobalScopes()->where('tenant_id', $company->id)->count())->toBe(15)
        ->and(PrintOrder::withoutGlobalScopes()->where('tenant_id', $company->id)->count())->toBe(25)
        ->and(OrderPayment::withoutGlobalScopes()->where('tenant_id', $company->id)->count())->toBeGreaterThan(0)
        ->and(Subscription::query()->where('tenant_id', $company->id)->where('status', 'active')->count())->toBe(1);
});

test('growth demo seeder refuses to run in production', function (): void {
    $this->app['env'] = 'production';

    (new GrowthDemoSeeder)->run();

    expect(Company::query()->where('slug', 'growth-demo')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'growth-owner@demo.test')->exists())->toBeFalse();
});
