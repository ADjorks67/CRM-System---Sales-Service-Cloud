<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests see the welcome page at the site root', function () {
    $this->get(route('welcome'))
        ->assertOk()
        ->assertSee('Every Printing Order. Every Customer. Everything in One Place.', false);
});

test('users can authenticate with valid credentials', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ]);

    $this->post(route('login.store'), [
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ])->assertRedirect(route('welcome'));

    $this->assertAuthenticatedAs($user);
});

test('login fails with invalid password and increments attempts', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ]);

    $this->from(route('login'))->post(route('login.store'), [
        'email' => 'rep@example.com',
        'password' => 'WrongPass1',
    ])->assertRedirect(route('login'))->assertSessionHasErrors('email');

    expect($user->fresh()->failed_login_attempts)->toBe(1);
});

test('account locks after five failed attempts', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->from(route('login'))->post(route('login.store'), [
            'email' => 'rep@example.com',
            'password' => 'WrongPass1',
        ]);
    }

    $user->refresh();
    expect($user->isLocked())->toBeTrue();

    $this->from(route('login'))->post(route('login.store'), [
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('lockout message points to forgot password', function () {
    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'locked@example.com',
        'password' => 'Password1!',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.store'), [
            'email' => 'locked@example.com',
            'password' => 'WrongPass1',
        ]);
    }

    $this->from(route('login'))->post(route('login.store'), [
        'email' => 'locked@example.com',
        'password' => 'Password1!',
    ])->assertSessionHasErrors([
        'email' => 'Too many attempts. Try again in 30 minutes, or use Forgot password to reset it.',
    ]);

    $this->assertGuest();
});

test('remember me checkbox is accepted', function () {
    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ]);

    $response = $this->post(route('login.store'), [
        'email' => 'rep@example.com',
        'password' => 'Password1!',
        'remember' => '1',
    ]);

    $response->assertRedirect(route('welcome'));
    $this->assertAuthenticated();
    expect($response->headers->getCookies())->not->toBeEmpty();
});

test('authenticated users are redirected away from login', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->actingAs($user)
        ->get(route('login'))
        ->assertRedirect(route('welcome'));
});

test('users can logout', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('inactive users cannot sign in', function () {
    User::factory()->inactive()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'inactive@example.com',
        'password' => 'Password1!',
    ]);

    $this->from(route('login'))->post(route('login.store'), [
        'email' => 'inactive@example.com',
        'password' => 'Password1!',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});
