<?php

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use App\Support\BrandColour;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    app(PlanCatalog::class)->syncFromConfig();
});

function settingsOwner(string $planCode, array $settings = []): User
{
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'settings' => $settings,
    ]);
    $plan = Plan::query()->where('code', $planCode)->firstOrFail();
    Subscription::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(30),
    ]);

    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
}

test('starter settings page hides growth-only settings', function (): void {
    $owner = settingsOwner('starter');

    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertOk()
        ->assertSee('Opening hours')
        ->assertSee('Receipt branding')
        ->assertDontSee('Email customers')
        ->assertDontSee('Daily summary')
        ->assertDontSee('WhatsApp message template')
        ->assertDontSee('Opening hours notes');
});

test('starter cannot persist growth-only settings via direct request', function (): void {
    $owner = settingsOwner('starter');

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), [
            'name' => $owner->company->name,
            'email_notifications_enabled' => '1',
            'daily_summary_enabled' => '1',
            'daily_summary_recipient' => 'owner@example.com',
            'whatsapp_template' => 'Custom template text',
            'send_test_email' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = $owner->company->fresh()->settings;

    expect($settings['email_notifications_enabled'] ?? null)->toBeFalse()
        ->and($settings['daily_summary_enabled'] ?? null)->toBeFalse()
        ->and($settings['whatsapp_template'] ?? null)->toBeNull();
});

test('growth settings page shows and saves growth-only settings', function (): void {
    $owner = settingsOwner('growth');

    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertOk()
        ->assertSee('Email customers')
        ->assertSee('Daily summary')
        ->assertSee('WhatsApp message template');

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), [
            'name' => $owner->company->name,
            'email_notifications_enabled' => '1',
            'daily_summary_enabled' => '1',
            'daily_summary_recipient' => 'reports@example.com',
            'whatsapp_template' => 'Custom template text',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = $owner->company->fresh()->settings;

    expect($settings['email_notifications_enabled'] ?? null)->toBeTrue()
        ->and($settings['daily_summary_enabled'] ?? null)->toBeTrue()
        ->and($settings['daily_summary_recipient'] ?? null)->toBe('reports@example.com')
        ->and($settings['whatsapp_template'] ?? null)->toBe('Custom template text');
});

test('brand colour rejects bad hex and low contrast with a suggestion', function (): void {
    $owner = settingsOwner('starter');

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), ['name' => $owner->company->name, 'receipt_brand_color' => 'blue'])
        ->assertSessionHasErrors('receipt_brand_color');

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), ['name' => $owner->company->name, 'receipt_brand_color' => '#FFFFFF'])
        ->assertSessionHasErrors('receipt_brand_color');

    expect(BrandColour::suggestionForWhiteText('#FFFFFF'))->not->toBe('#FFFFFF')
        ->and(BrandColour::passesOnWhiteText(BrandColour::suggestionForWhiteText('#FFD166')))->toBeTrue()
        ->and(BrandColour::suggestionForWhiteText('#1B4332'))->toBe('#1B4332');
});
