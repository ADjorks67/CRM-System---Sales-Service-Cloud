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

test('shop owner can export customer personal data as json', function () {
    $shop = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'email' => 'export.me@example.test',
        'name' => 'Export Subject',
    ]);

    $response = $this->actingAs($owner)
        ->post(route('gdpr.export'), [
            'subject_type' => 'customer',
            'subject_id' => $customer->id,
        ]);

    $response->assertOk();
    expect($response->streamedContent())->toContain('export.me@example.test');

    expect(GdprAudit::query()->where('action', 'export')->where('subject_id', $customer->id)->exists())->toBeTrue();
});

test('admin can export user personal data as json', function () {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();
    $subject = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'email' => 'user.export@example.test',
        'name' => 'Export User',
    ]);

    $response = $this->actingAs($admin)
        ->post(route('gdpr.export'), [
            'subject_type' => 'user',
            'subject_id' => $subject->id,
        ]);

    $response->assertOk();
    expect($response->streamedContent())->toContain('user.export@example.test');
});
