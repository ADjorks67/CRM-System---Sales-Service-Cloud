<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests can open setup when no administrator exists', function () {
    $this->get(route('setup'))
        ->assertOk()
        ->assertSee('Set up Relata', false)
        ->assertSee('Company name', false)
        ->assertSee('Your name', false)
        ->assertSee('Confirm password', false);
});

test('setup creates the company and signs in the first administrator', function () {
    $this->post(route('setup.store'), [
        'company_name' => 'Northwind',
        'name' => 'Ada Admin',
        'email' => 'ada@northwind.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ])->assertRedirect(route('welcome'));

    $company = Company::query()->where('name', 'Northwind')->first();
    $user = User::query()->where('email', 'ada@northwind.test')->first();

    expect($company)->not->toBeNull()
        ->and($user)->not->toBeNull()
        ->and($user->company_id)->toBe($company->id)
        ->and($user->hasRole(RoleSlug::SystemAdministrator))->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->passwordHistories)->toHaveCount(1);

    $this->assertAuthenticatedAs($user);
});

test('setup is refused once an administrator exists', function () {
    User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->get(route('setup'))
        ->assertRedirect(route('login'));

    $this->post(route('setup.store'), [
        'company_name' => 'Other Co',
        'name' => 'Second Admin',
        'email' => 'second@example.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ])->assertRedirect(route('login'));

    expect(User::query()->where('email', 'second@example.test')->exists())->toBeFalse()
        ->and(Company::query()->where('name', 'Other Co')->exists())->toBeFalse();
});

test('setup requires the company and a valid password', function () {
    $this->from(route('setup'))->post(route('setup.store'), [])
        ->assertRedirect(route('setup'))
        ->assertSessionHasErrors(['company_name', 'name', 'email', 'password']);

    $this->from(route('setup'))->post(route('setup.store'), [
        'company_name' => 'Northwind',
        'name' => 'Ada Admin',
        'email' => 'ada@northwind.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('setup'))
        ->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'ada@northwind.test')->exists())->toBeFalse();
});

test('setup still works when other staff exist but no administrator does', function () {
    User::factory()->withRole(RoleSlug::SalesRepresentative->value)->create();

    $this->post(route('setup.store'), [
        'company_name' => 'Northwind',
        'name' => 'Ada Admin',
        'email' => 'ada@northwind.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ])->assertRedirect(route('welcome'));

    $this->assertAuthenticated();
    expect(User::query()->whereHas('role', fn ($query) => $query->where('slug', RoleSlug::SystemAdministrator->value))->count())->toBe(1);
});
