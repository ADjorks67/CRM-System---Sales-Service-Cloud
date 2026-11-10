<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('owner can register a shop and complete setup wizard after activating subscription', function (): void {
    Notification::fake();

    $response = $this->post(route('register.shop.store'), [
        'name' => 'Efua Owner',
        'shop_name' => 'Cape Coast Prints',
        'phone' => '0205556677',
        'email' => 'owner@example.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'plan_code' => 'starter',
        'consent' => '1',
    ]);

    $response->assertRedirect(route('verification.notice'));
    $this->assertAuthenticated();

    $company = Company::query()->where('name', 'Cape Coast Prints')->first();
    expect($company)->not->toBeNull()
        ->and($company->setup_completed)->toBeFalse()
        ->and($company->subscription?->status)->toBe('pending');

    $owner = User::query()->where('email', 'owner@example.test')->firstOrFail();
    $owner->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($owner->fresh());

    // Payment verification activates entitlements; tests simulate verified activation.
    app(EntitlementService::class)->ensureStarterSubscription($company);

    $this->get(route('setup.wizard'))->assertOk();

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
