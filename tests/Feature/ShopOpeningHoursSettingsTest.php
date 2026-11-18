<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Support\OpeningHours;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function shopOwnerWithSettings(array $settings = []): User
{
    $company = Company::factory()->create([
        'setup_completed' => true,
        'settings' => $settings,
    ]);

    return User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $company->id,
        'email_verified_at' => now(),
    ]);
}

test('shop settings shows weekly opening hours schedule', function (): void {
    $owner = shopOwnerWithSettings([
        'opening_hours' => 'Mon–Sat 8am–6pm',
    ]);

    $this->actingAs($owner)
        ->get(route('shop.settings.edit'))
        ->assertOk()
        ->assertSee('Opening hours')
        ->assertSee('Monday')
        ->assertSee('Sunday')
        ->assertSee('Opening hours notes')
        ->assertSee('Mon–Sat 8am–6pm'); // legacy text migrated into notes
});

test('owner can save weekly schedule and notes', function (): void {
    $owner = shopOwnerWithSettings();

    $payload = [
        'name' => $owner->company->name,
        'phone' => '0241112233',
        'opening_hours_notes' => 'Orders after 5pm go to the next working day.',
        'opening_hours_schedule' => [
            'monday' => ['open' => '1', 'opens_at' => '08:00', 'closes_at' => '17:00'],
            'tuesday' => ['open' => '1', 'opens_at' => '08:00', 'closes_at' => '17:00'],
            'wednesday' => ['open' => '1', 'opens_at' => '08:00', 'closes_at' => '17:00'],
            'thursday' => ['open' => '1', 'opens_at' => '08:00', 'closes_at' => '17:00'],
            'friday' => ['open' => '1', 'opens_at' => '08:00', 'closes_at' => '17:00'],
            'saturday' => ['open' => '1', 'opens_at' => '09:00', 'closes_at' => '14:00'],
            'sunday' => ['open' => '0', 'opens_at' => '08:00', 'closes_at' => '17:00'],
        ],
    ];

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = $owner->company->fresh()->settings;

    expect($settings['opening_hours_schedule']['sunday']['open'])->toBeFalse()
        ->and($settings['opening_hours_schedule']['saturday']['opens_at'])->toBe('09:00')
        ->and($settings['opening_hours_schedule']['saturday']['closes_at'])->toBe('14:00')
        ->and($settings['opening_hours_notes'])->toBe('Orders after 5pm go to the next working day.')
        ->and($settings['opening_hours'])->toBeString();
});

test('open days require valid opening and closing times', function (): void {
    $owner = shopOwnerWithSettings();

    $this->actingAs($owner)
        ->from(route('shop.settings.edit'))
        ->put(route('shop.settings.update'), [
            'name' => $owner->company->name,
            'opening_hours_schedule' => [
                'monday' => ['open' => '1', 'opens_at' => '17:00', 'closes_at' => '08:00'],
                'tuesday' => ['open' => '0'],
                'wednesday' => ['open' => '0'],
                'thursday' => ['open' => '0'],
                'friday' => ['open' => '0'],
                'saturday' => ['open' => '0'],
                'sunday' => ['open' => '0'],
            ],
        ])
        ->assertRedirect(route('shop.settings.edit'))
        ->assertSessionHasErrors('opening_hours_schedule.monday.closes_at');
});

test('opening hours helper converts legacy free text into notes', function (): void {
    $form = OpeningHours::forForm([
        'opening_hours' => 'Mon–Sun 8am–6pm',
    ]);

    expect($form['notes'])->toBe('Mon–Sun 8am–6pm')
        ->and($form['schedule']['monday']['open'])->toBeTrue()
        ->and($form['schedule']['sunday']['open'])->toBeFalse();
});
