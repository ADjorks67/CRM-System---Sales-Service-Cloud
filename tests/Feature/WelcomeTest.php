<?php

use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests see the welcome page at the site root', function () {
    expect(route('welcome', absolute: false))->toBe('/');

    $this->get('/')
        ->assertOk()
        ->assertSee('Welcome to Relata', false)
        ->assertSee('How it works', false)
        ->assertSee('What you can do', false)
        ->assertSee('Create your shop', false)
        ->assertSee('Orders without customer logins', false)
        ->assertSee('class="btn btn-primary"', false);
});

test('the legacy welcome path redirects to the site root', function () {
    $this->get('/welcome')
        ->assertStatus(301)
        ->assertRedirect('/');
});

test('welcome links guests to shop registration', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(route('register.shop'), false)
        ->assertSee('Log in', false);
});
