<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('a new user is sent to change the temporary password after sign-in', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'email' => 'rep@example.com',
        'password' => 'Password1!',
        'must_change_password' => true,
    ]);

    $this->post(route('login.store'), [
        'email' => 'rep@example.com',
        'password' => 'Password1!',
    ])->assertRedirect(route('password.force'));

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertRedirect(route('password.force'));
});

test('the user can replace the temporary password and continue', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'password' => 'Password1!',
        'must_change_password' => true,
    ]);

    $this->actingAs($user)
        ->post(route('password.force.store'), [
            'password' => 'NewPassword2!',
            'password_confirmation' => 'NewPassword2!',
        ])
        ->assertRedirect(route('welcome'));

    $user->refresh();

    expect($user->must_change_password)->toBeFalse();

    $this->actingAs($user->fresh())
        ->get(route('welcome'))
        ->assertRedirect(route('platform.companies.index'));
});

test('the temporary password cannot be reused', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'password' => 'Password1!',
        'must_change_password' => true,
    ]);

    $this->actingAs($user)
        ->from(route('password.force'))
        ->post(route('password.force.store'), [
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
        ])
        ->assertRedirect(route('password.force'))
        ->assertSessionHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

test('a user who must change their password can still sign out', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'must_change_password' => true,
    ]);

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
