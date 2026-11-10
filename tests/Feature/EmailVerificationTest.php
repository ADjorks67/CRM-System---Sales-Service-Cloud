<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Notifications\EmailVerificationCodeNotification;
use App\Services\EmailVerificationCodeService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('registration sends verification code and redirects to notice before billing', function (): void {
    Notification::fake();

    $this->post(route('register.shop.store'), [
        'shop_name' => 'Verify Press',
        'name' => 'Owner',
        'email' => 'owner-verify@example.com',
        'phone' => '0241112233',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'plan_code' => 'starter',
        'consent' => '1',
    ])->assertRedirect(route('verification.notice'));

    $user = User::query()->where('email', 'owner-verify@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->toBeNull()
        ->and(Company::query()->where('name', 'Verify Press')->count())->toBe(1);

    Notification::assertSentTo($user, EmailVerificationCodeNotification::class);
});

test('unverified owner cannot open billing until email is verified', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->unverified()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
    ]);

    $this->actingAs($owner)
        ->get(route('billing.index'))
        ->assertRedirect(route('verification.notice'));
});

test('valid verification code verifies email and allows billing', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->unverified()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
    ]);

    Cache::put('email_verification_code:'.$owner->id, [
        'hash' => Hash::make('123456'),
        'attempts' => 0,
    ], now()->addMinutes(EmailVerificationCodeService::CODE_TTL_MINUTES));

    $this->actingAs($owner)
        ->post(route('verification.verify'), ['code' => '123456'])
        ->assertRedirect();

    expect($owner->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($owner->fresh())
        ->get(route('billing.index'))
        ->assertOk();
});

test('invalid verification code is rejected', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->unverified()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
    ]);

    Cache::put('email_verification_code:'.$owner->id, [
        'hash' => Hash::make('123456'),
        'attempts' => 0,
    ], now()->addMinutes(EmailVerificationCodeService::CODE_TTL_MINUTES));

    $this->actingAs($owner)
        ->post(route('verification.verify'), ['code' => '000000'])
        ->assertSessionHasErrors('code');

    expect($owner->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('legacy signed verification links redirect to the code form', function (): void {
    $shop = Company::factory()->create();
    $owner = User::factory()->unverified()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
    ]);

    $this->actingAs($owner)
        ->get(route('verification.verify.link', ['id' => $owner->id, 'hash' => sha1($owner->email)]))
        ->assertRedirect(route('verification.notice'));

    expect($owner->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('resend verification is throttled', function (): void {
    Notification::fake();

    $shop = Company::factory()->create();
    $owner = User::factory()->unverified()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
    ]);

    $this->actingAs($owner);

    for ($i = 0; $i < 6; $i++) {
        $this->post(route('verification.send'))->assertRedirect();
    }

    $this->post(route('verification.send'))->assertStatus(429);
});

test('duplicate registration email is rejected without a second company', function (): void {
    User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'email' => 'dup@example.com',
        'company_id' => Company::factory()->create(['name' => 'First'])->id,
    ]);

    $before = Company::query()->count();

    $this->post(route('register.shop.store'), [
        'shop_name' => 'Second Shop',
        'name' => 'Other',
        'email' => 'dup@example.com',
        'phone' => '0249998877',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'plan_code' => 'starter',
        'consent' => '1',
    ])->assertSessionHasErrors('email');

    expect(Company::query()->count())->toBe($before)
        ->and(Company::query()->where('name', 'Second Shop')->exists())->toBeFalse();
});
