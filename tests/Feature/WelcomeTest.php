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

test('welcome contact section respects missing contact config', function () {
    config(['relata.contact.email' => null, 'relata.contact.whatsapp' => null]);

    $this->get('/')
        ->assertOk()
        ->assertSee('RELATA_SUPPORT_EMAIL', false)
        ->assertDontSee('mailto:', false)
        ->assertDontSee('wa.me/', false);
});

test('welcome contact section shows configured whatsapp and obfuscated email', function () {
    config([
        'relata.contact.display_name' => 'Relata Helpdesk',
        'relata.contact.email' => 'shops@relata.test',
        'relata.contact.whatsapp' => '233501234567',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('id="contact"', false)
        ->assertSee('Talk to us')
        ->assertSee('Message us on WhatsApp', false)
        ->assertSee('wa.me/233501234567', false)
        ->assertSee('Email us', false)
        ->assertSee('Accra, Ghana', false)
        ->assertDontSee('shops@relata.test', false)
        ->assertDontSee('mailto:', false);
});
