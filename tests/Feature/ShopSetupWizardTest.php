<?php

use App\Models\Branch;
use App\Models\Company;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('owner can register a shop and complete setup wizard', function (): void {
    $response = $this->post(route('register.shop.store'), [
        'name' => 'Efua Owner',
        'shop_name' => 'Cape Coast Prints',
        'phone' => '0205556677',
        'email' => 'owner@example.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'consent' => '1',
    ]);

    $response->assertRedirect(route('setup.wizard'));
    $this->assertAuthenticated();

    $company = Company::query()->where('name', 'Cape Coast Prints')->first();
    expect($company)->not->toBeNull()
        ->and($company->setup_completed)->toBeFalse();

    $this->post(route('setup.wizard.update'), [
        'shop_name' => 'Cape Coast Prints',
        'slug' => 'cape-coast-prints',
        'branch_name' => 'Main counter',
        'branch_phone' => '0205556677',
        'branch_city' => 'Cape Coast',
    ])->assertRedirect(route('today'));

    $company->refresh();
    expect($company->setup_completed)->toBeTrue()
        ->and($company->slug)->toBe('cape-coast-prints');

    $branch = Branch::withoutGlobalScopes()->where('tenant_id', $company->id)->first();
    expect($branch?->name)->toBe('Main counter');
});

test('setup wizard requires authentication', function (): void {
    $this->get(route('setup.wizard'))->assertRedirect(route('login'));
});
