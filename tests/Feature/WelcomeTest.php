<?php

use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests see the welcome page at the site root', function () {
    expect(route('welcome', absolute: false))->toBe('/');

    $this->get('/')
        ->assertOk()
        ->assertSee('Every Printing Order. Every Customer. Everything in One Place.', false)
        ->assertSee('id="about"', false)
        ->assertSee('id="features"', false)
        ->assertSee('id="how-it-works"', false)
        ->assertSee('id="pricing"', false)
        ->assertSee('id="get-started"', false)
        ->assertSee('id="contact"', false)
        ->assertSee('Built for the Way Printing Shops Work', false)
        ->assertSee('Customer Order Requests', false)
        ->assertSee('GH₵ 60', false)
        ->assertSee('GH₵ 300', false)
        ->assertSee('Get Started Now', false)
        ->assertSee('Preview · illustrative only', false);
});

test('the legacy welcome path redirects to the site root', function () {
    $this->get('/welcome')
        ->assertStatus(301)
        ->assertRedirect('/');
});

test('welcome links guests to shop registration and login', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(route('register.shop'), false)
        ->assertSee(route('login'), false)
        ->assertSee(route('legal.privacy'), false)
        ->assertSee(route('legal.terms'), false);
});

test('welcome contact section respects missing contact email config', function () {
    config(['relata.contact_email' => null]);

    $this->get('/')
        ->assertOk()
        ->assertSee('RELATA_CONTACT_EMAIL', false)
        ->assertDontSee('mailto:', false);
});

test('welcome contact section shows configured email', function () {
    config(['relata.contact_email' => 'shops@relata.test']);

    $this->get('/')
        ->assertOk()
        ->assertSee('mailto:shops@relata.test', false)
        ->assertSee('shops@relata.test', false);
});
