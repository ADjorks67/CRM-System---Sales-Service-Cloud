<?php

use App\Enums\RoleSlug;
use App\Models\User;
use App\Services\PasswordHistoryService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('password reset link can be requested', function () {
    Notification::fake();

    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
    ]);

    $this->post(route('password.email'), ['email' => 'rep@example.com'])
        ->assertSessionHas('success');

    Notification::assertSentTo($user, ResetPassword::class);
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
        'must_change_password' => true,
    ]);

    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'rep@example.com',
        'password' => 'Password2!',
        'password_confirmation' => 'Password2!',
    ])->assertRedirect(route('login'));

    $fresh = $user->fresh();
    expect(Hash::check('Password2!', $fresh->password))->toBeTrue()
        ->and($fresh->must_change_password)->toBeFalse();
});

test('password reset link works even when another user is already signed in', function () {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
    ]);

    $token = Password::createToken($user);

    $this->actingAs($admin)
        ->get(route('password.reset', ['token' => $token, 'email' => 'rep@example.com']))
        ->assertOk()
        ->assertSee('Reset password', false);

    $this->assertGuest();
});

test('password reset rejects reuse of last five passwords', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ]);

    app(PasswordHistoryService::class)->store($user, 'Password1!');

    $token = Password::createToken($user);

    $this->from(route('password.reset', ['token' => $token]))
        ->post(route('password.update'), [
            'token' => $token,
            'email' => 'rep@example.com',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
        ])
        ->assertSessionHasErrors('password');
});

test('locked accounts can still request and use a password reset link', function () {
    Notification::fake();

    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'locked@example.com',
        'password' => 'Password1!',
    ]);

    for ($i = 0; $i < User::LOCKOUT_ATTEMPTS; $i++) {
        $this->post(route('login.store'), [
            'email' => 'locked@example.com',
            'password' => 'WrongPass1',
        ]);
    }

    expect($user->fresh()->isLocked())->toBeTrue();

    $token = Password::createToken($user);

    $this->get(route('password.reset', ['token' => $token, 'email' => 'locked@example.com']))
        ->assertOk();

    $this->post(route('password.email'), ['email' => 'locked@example.com'])
        ->assertSessionHas('success');

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'locked@example.com',
        'password' => 'FreshPass2!',
        'password_confirmation' => 'FreshPass2!',
    ])->assertRedirect(route('login'));

    $fresh = $user->fresh();
    expect($fresh->isLocked())->toBeFalse()
        ->and($fresh->failed_login_attempts)->toBe(0);

    $this->post(route('login.store'), [
        'email' => 'locked@example.com',
        'password' => 'FreshPass2!',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($fresh);
});

test('successful reset clears the account login throttle', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'throttled@example.com',
        'password' => 'Password1!',
    ]);

    for ($i = 0; $i < 4; $i++) {
        $this->post(route('login.store'), [
            'email' => 'throttled@example.com',
            'password' => 'WrongPass1',
        ]);
    }

    expect(RateLimiter::attempts('login|throttled@example.com'))->toBe(4);

    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'throttled@example.com',
        'password' => 'FreshPass2!',
        'password_confirmation' => 'FreshPass2!',
    ])->assertRedirect(route('login'));

    expect(RateLimiter::attempts('login|throttled@example.com'))->toBe(0);
});

test('reset submit is limited to ten attempts per hour per token and per ip', function () {
    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ]);

    $payload = fn (string $token): array => [
        'token' => $token,
        'email' => 'rep@example.com',
        'password' => 'BrandNewPass1!',
        'password_confirmation' => 'BrandNewPass1!',
    ];

    $post = fn (array $data, string $ip) => $this->call(
        'POST', route('password.update'), $data, [], [], ['REMOTE_ADDR' => $ip]
    );

    for ($i = 0; $i < 10; $i++) {
        $post($payload('token-a'), '10.0.0.1')->assertSessionHasErrors('email');
    }

    $post($payload('token-a'), '10.0.0.1')
        ->assertSessionHasErrors(['email' => 'Too many attempts. Please try again later.']);

    // The per-token limit applies even from a different IP.
    $post($payload('token-a'), '10.0.0.2')
        ->assertSessionHasErrors(['email' => 'Too many attempts. Please try again later.']);

    // The per-IP limit applies to a different token from the same IP.
    $post($payload('token-b'), '10.0.0.1')
        ->assertSessionHasErrors(['email' => 'Too many attempts. Please try again later.']);

    // A fresh token from a fresh IP still reaches the broker (invalid token error).
    $post($payload('token-b'), '10.0.0.3')
        ->assertSessionHasErrors(['email' => 'This password reset token is invalid.']);
});

test('forgot password response does not reveal whether the account exists', function () {
    Notification::fake();

    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'known@example.com',
    ]);

    $known = $this->post(route('password.email'), ['email' => 'known@example.com']);
    $known->assertSessionHas('success', 'We have emailed your password reset link.')
        ->assertSessionDoesntHaveErrors();

    $unknown = $this->post(route('password.email'), ['email' => 'ghost@example.com']);
    $unknown->assertSessionHas('success', 'We have emailed your password reset link.')
        ->assertSessionDoesntHaveErrors();
});

test('password reset limits are not shared across accounts', function () {
    $first = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'first@example.com',
        'password' => 'Password1!',
    ]);
    $second = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'second@example.com',
        'password' => 'Password1!',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('password.email'), ['email' => 'first@example.com']);
    }

    // first@example.com is now over the forgot-password limit but still gets
    // the generic response; second@example.com is unaffected.
    $this->post(route('password.email'), ['email' => 'first@example.com'])
        ->assertSessionHas('success');

    $this->post(route('password.email'), ['email' => 'second@example.com'])
        ->assertSessionHas('success');

    expect(RateLimiter::attempts('password-email|first@example.com|127.0.0.1'))->toBe(5)
        ->and(RateLimiter::attempts('password-email|second@example.com|127.0.0.1'))->toBe(1);

    $token = Password::createToken($second);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'second@example.com',
        'password' => 'FreshPass2!',
        'password_confirmation' => 'FreshPass2!',
    ])->assertRedirect(route('login'));

    expect(Hash::check('FreshPass2!', $second->fresh()->password))->toBeTrue();
});

test('password complexity is enforced on reset', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
    ]);

    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'rep@example.com',
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');
});
