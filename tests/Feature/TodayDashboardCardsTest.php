<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('today card counts match filtered order lists', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'confirmed_deadline_at' => now('Africa/Accra')->setTime(15, 0),
        'reference' => 'RL-DUE1',
    ]);
    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::ReadyForCollection,
        'reference' => 'RL-READY',
    ]);

    $this->actingAs($owner)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('Due today', false)
        ->assertSee('Ready for collection', false)
        ->assertSee('>1<', false)
        ->assertSee('Open filtered list', false);

    $this->actingAs($owner)
        ->get(route('orders.index', ['filter' => 'due_today']))
        ->assertOk()
        ->assertSee('RL-DUE1');

    $this->actingAs($owner)
        ->get(route('orders.index', ['filter' => 'ready']))
        ->assertOk()
        ->assertSee('RL-READY');
});
