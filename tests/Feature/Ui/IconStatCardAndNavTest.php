<?php

use App\Enums\RoleSlug;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Blade;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('the icon component renders one shared stroke', function () {
    $html = Blade::render('<x-icon name="leads" />');

    expect($html)->toContain('viewBox="0 0 24 24"')
        ->and($html)->toContain('stroke="currentColor"')
        ->and($html)->toContain('stroke-width="1.75"')
        ->and($html)->toContain('stroke-linecap="round"')
        ->and($html)->toContain('stroke-linejoin="round"');
});

test('a stat card links to its list and formats money', function () {
    $html = Blade::render(<<<'BLADE'
        <x-stat-card
            label="Open pipeline"
            :value="80000"
            format="currency"
            href="/opportunities?view=open"
            icon="opportunities"
            caption="Sum of open opportunity amounts"
        />
    BLADE);

    expect($html)->toContain('href="/opportunities?view=open"')
        ->and($html)->toContain('Open pipeline')
        ->and($html)->toContain('$80,000.00')
        ->and($html)->toContain('stat-card-value');
});

test('a zero stat card shows zero and a hint link', function () {
    $html = Blade::render(<<<'BLADE'
        <x-stat-card
            label="Open pipeline"
            :value="0"
            format="currency"
            href="/opportunities?view=open"
            hint="Add a deal"
            hint-href="/opportunities/create"
            icon="opportunities"
            caption="Sum of open opportunity amounts"
        />
    BLADE);

    expect($html)->toContain('>0<')
        ->and($html)->toContain('Add a deal')
        ->and($html)->toContain('href="/opportunities/create"')
        ->and($html)->not->toContain('$0');
});

test('a loading stat card shows a skeleton', function () {
    $html = Blade::render('<x-stat-card label="Open pipeline" loading />');

    expect($html)->toContain('aria-busy="true"')
        ->and($html)->toContain('skeleton');
});

test('the current page is marked in the sidebar', function () {
    $user = User::factory()->withRole(RoleSlug::SalesRepresentative->value)->create();

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee('crm-nav-link is-active', false);
});

test('the sidebar shows an open task count only when tasks are open', function () {
    $user = User::factory()->withRole(RoleSlug::SalesRepresentative->value)->create();

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertOk()
        ->assertDontSee('nav-count', false);

    Task::factory()->ownedBy($user)->create(['subject' => 'Badge task']);

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertOk()
        ->assertSee('class="nav-count">1<', false);
});
