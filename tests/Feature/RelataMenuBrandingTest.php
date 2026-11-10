<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('relata owner menu shows privacy users and hides api tokens', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($owner)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('Privacy and my data', false)
        ->assertSee('Users', false)
        ->assertDontSee('API tokens', false)
        ->assertDontSee('Printing CRM', false)
        ->assertSee('>Relata<', false);
});

test('relata assistant can open privacy but not users or billing', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);

    $this->actingAs($assistant)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('Privacy and my data', false)
        ->assertDontSee('>Users<', false);

    $this->actingAs($assistant)->get(route('users.index'))->assertForbidden();
    $this->actingAs($assistant)->get(route('billing.index'))->assertForbidden();
    $this->actingAs($assistant)->get(route('gdpr.index'))->assertOk();
});
