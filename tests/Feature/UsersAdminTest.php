<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('platform administrator can view users index', function () {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertSee('Users', false);
});

test('platform administrator can create a shop assistant style user', function () {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();
    $role = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'New Assistant',
            'email' => 'new.assistant@example.com',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'role_id' => $role->id,
            'is_active' => '1',
        ])
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', [
        'email' => 'new.assistant@example.com',
        'role_id' => $role->id,
        'must_change_password' => true,
    ]);
});

test('legacy crm roles cannot be assigned', function () {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();
    $role = Role::query()->where('slug', RoleSlug::SalesRepresentative->value)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Blocked Legacy',
            'email' => 'blocked.legacy@example.com',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'role_id' => $role->id,
        ])
        ->assertSessionHasErrors('role_id');
});

test('shop owner can create up to two assistants', function () {
    $shop = Company::factory()->create();
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $role = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    foreach (['a1@shop.test', 'a2@shop.test'] as $email) {
        $this->actingAs($owner)
            ->post(route('users.store'), [
                'name' => 'Assistant',
                'email' => $email,
                'password' => 'Password1!',
                'password_confirmation' => 'Password1!',
                'role_id' => $role->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('users.index'));
    }

    $this->actingAs($owner)
        ->post(route('users.store'), [
            'name' => 'Third',
            'email' => 'a3@shop.test',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'role_id' => $role->id,
            'is_active' => '1',
        ])
        ->assertSessionHasErrors('role_id');
});

test('shop assistant cannot manage users', function () {
    $shop = Company::factory()->create();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $role = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    $this->actingAs($assistant)
        ->post(route('users.store'), [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'role_id' => $role->id,
        ])
        ->assertForbidden();
});
