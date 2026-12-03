<?php

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    app(PlanCatalog::class)->syncFromConfig();
});

function legalRegistrationPayload(array $overrides = []): array
{
    return array_merge([
        'shop_name' => 'Legal Press',
        'name' => 'Owner',
        'email' => 'owner-legal@example.com',
        'phone' => '0241112233',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'plan_code' => 'starter',
        'consent' => '1',
    ], $overrides);
}

function legalOwnerWithSubscription(string $termsVersion = '1.0'): User
{
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'accepted_terms_version' => $termsVersion,
        'accepted_terms_at' => now(),
    ]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'slug' => 'main', 'is_primary' => true]);
    $plan = Plan::query()->where('code', 'starter')->firstOrFail();
    Subscription::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(30),
    ]);

    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
        'accepted_terms_version' => $termsVersion,
        'accepted_terms_at' => now(),
    ]);
}

test('terms and privacy pages render with version and last updated', function (): void {
    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSee('Terms of Use')
        ->assertSee('Version '.config('relata.legal.terms.version'))
        ->assertSee('Last updated '.config('relata.legal.terms.updated_on'));

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('Privacy Policy')
        ->assertSee('Version '.config('relata.legal.privacy.version'))
        ->assertSee('Last updated '.config('relata.legal.privacy.updated_on'));

    $this->get(route('legal.data-requests'))->assertOk();
});

test('shop sign-up fails without terms acceptance', function (): void {
    $this->post(route('register.shop.store'), legalRegistrationPayload(['consent' => null]))
        ->assertSessionHasErrors('consent');

    expect(User::query()->count())->toBe(0)
        ->and(Company::query()->count())->toBe(0);
});

test('shop sign-up stores accepted terms version and time on user and company', function (): void {
    $this->post(route('register.shop.store'), legalRegistrationPayload())
        ->assertRedirect(route('verification.notice'));

    $user = User::query()->where('email', 'owner-legal@example.com')->firstOrFail();
    $company = $user->company;

    expect($user->accepted_terms_version)->toBe(config('relata.legal.terms.version'))
        ->and($user->accepted_terms_at)->not->toBeNull()
        ->and($company->accepted_terms_version)->toBe(config('relata.legal.terms.version'))
        ->and($company->accepted_terms_at)->not->toBeNull();
});

test('outdated terms version prompts acceptance on next visit', function (): void {
    Config::set('relata.legal.terms.version', '2.0');
    $owner = legalOwnerWithSubscription('1.0');

    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertRedirect(route('terms.accept'));

    $this->actingAs($owner)
        ->get(route('terms.accept'))
        ->assertOk()
        ->assertSee('Terms and Privacy Policy updated')
        ->assertSee('version 2.0');

    $this->actingAs($owner)
        ->post(route('terms.accept.store'), ['accept' => '1'])
        ->assertRedirect();

    $owner->refresh();
    $owner->company->refresh();

    expect($owner->accepted_terms_version)->toBe('2.0')
        ->and($owner->accepted_terms_at)->not->toBeNull()
        ->and($owner->company->accepted_terms_version)->toBe('2.0');

    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertOk();
});

test('current terms version does not prompt', function (): void {
    $version = config('relata.legal.terms.version');
    $owner = legalOwnerWithSubscription($version);

    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertOk();
});

test('guests and platform admins are not prompted', function (): void {
    $admin = User::factory()->create(['company_id' => null]);

    $this->actingAs($admin)->get(route('terms.accept'))->assertRedirect();
    $this->get(route('terms.accept'))->assertRedirect();
});

test('contact details come from config and email is not printed raw', function (): void {
    Config::set('relata.contact.display_name', 'Relata Helpdesk');
    Config::set('relata.contact.email', 'support@relata.test');
    Config::set('relata.contact.whatsapp', '233501234567');

    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('id="contact"', false)
        ->assertSee('Talk to us')
        ->assertSee('Message us on WhatsApp')
        ->assertSee('wa.me/233501234567', false)
        ->assertSee('Email us')
        ->assertDontSee('support@relata.test', false)
        ->assertDontSee('mailto:', false);

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSee('Relata Helpdesk')
        ->assertSee('wa.me/233501234567', false)
        ->assertDontSee('support@relata.test', false);
});

test('footer links appear on landing, order form, tracking and staff app', function (): void {
    $shop = Company::factory()->create([
        'slug' => 'footer-shop',
        'setup_completed' => true,
        'orders_paused' => false,
    ]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'slug' => 'main', 'is_primary' => true]);

    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee(route('legal.terms'), false)
        ->assertSee(route('legal.privacy'), false);

    $this->get(route('public.orders.create', $shop->slug))
        ->assertOk()
        ->assertSee(route('legal.terms'), false)
        ->assertSee(route('legal.privacy'), false)
        ->assertSee('Privacy Policy');

    $this->get(route('public.orders.track.lookup', $shop->slug))
        ->assertOk()
        ->assertSee(route('legal.terms'), false)
        ->assertSee(route('legal.privacy'), false);

    $owner = legalOwnerWithSubscription(config('relata.legal.terms.version'));
    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertOk()
        ->assertSee(route('legal.terms'), false)
        ->assertSee(route('legal.privacy'), false);
});
