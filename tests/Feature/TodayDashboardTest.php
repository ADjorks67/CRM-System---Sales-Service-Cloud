<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('today dashboard renders for authenticated shop user', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $user = User::factory()->create(['company_id' => $shop->id]);

    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::NewRequest,
        'requested_deadline_at' => now()->addHours(3),
    ]);

    $this->actingAs($user)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('What needs attention')
        ->assertSee('Due today');
});

test('today poll is tenant scoped', function (): void {
    $shopA = Company::factory()->create();
    $shopB = Company::factory()->create();
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shopA->id]);

    PrintOrder::factory()->create(['tenant_id' => $shopA->id, 'reference' => 'RL-AAAA']);
    PrintOrder::factory()->create(['tenant_id' => $shopB->id, 'reference' => 'RL-BBBB']);

    $json = $this->actingAs($user)
        ->getJson(route('today.poll', ['since' => now()->subHour()->toIso8601String()]))
        ->assertOk()
        ->json('new_orders');

    $refs = collect($json)->pluck('reference');
    expect($refs)->toContain('RL-AAAA')->not->toContain('RL-BBBB');
});
