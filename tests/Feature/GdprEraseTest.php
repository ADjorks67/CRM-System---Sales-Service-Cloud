<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Customer;
use App\Models\GdprAudit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('shop owner can anonymize customer pii and retain the row', function () {
    $shop = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'email' => 'erase.me@example.test',
        'name' => 'Erase Me',
        'phone' => '555-0100',
    ]);

    $this->actingAs($owner)
        ->post(route('gdpr.anonymize'), [
            'subject_type' => 'customer',
            'subject_id' => $customer->id,
            'confirmation' => 'ANONYMIZE',
        ])
        ->assertRedirect(route('gdpr.index'));

    $customer->refresh();

    expect($customer->name)->toStartWith('Anonymized Customer')
        ->and($customer->email)->toEndWith('@anonymized.invalid')
        ->and($customer->phone)->not->toBe('555-0100')
        ->and(GdprAudit::query()->where('action', 'anonymize')->where('subject_id', $customer->id)->exists())->toBeTrue();
});

test('admin cannot anonymize own user account', function () {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->actingAs($admin)
        ->from(route('gdpr.index'))
        ->post(route('gdpr.anonymize'), [
            'subject_type' => 'user',
            'subject_id' => $admin->id,
            'confirmation' => 'ANONYMIZE',
        ])
        ->assertRedirect(route('gdpr.index'))
        ->assertSessionHasErrors('subject_id');

    $admin->refresh();

    expect($admin->email)->not->toEndWith('@anonymized.invalid');
});

test('non admin cannot anonymize', function () {
    $user = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create();
    $customer = Customer::factory()->create();

    $this->actingAs($user)
        ->post(route('gdpr.anonymize'), [
            'subject_type' => 'customer',
            'subject_id' => $customer->id,
        ])
        ->assertForbidden();
});
