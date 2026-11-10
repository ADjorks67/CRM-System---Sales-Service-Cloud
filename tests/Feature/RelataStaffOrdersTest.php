<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\RelataHome;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function relataStaff(): array
{
    $company = Company::factory()->create(['setup_completed' => true, 'slug' => 'test-press']);
    Branch::factory()->create(['tenant_id' => $company->id, 'is_primary' => true]);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $company->id,
    ]);

    return [$company, $user];
}

test('relata login home resolves to today', function (): void {
    [, $user] = relataStaff();

    expect(RelataHome::url($user))->toBe(route('today'));
});

test('staff can list and open an order', function (): void {
    [$company, $user] = relataStaff();
    $order = PrintOrder::factory()->create(['tenant_id' => $company->id]);

    $this->actingAs($user)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee($order->reference);

    $this->actingAs($user)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee($order->reference);
});

test('staff can create a three-field manual order', function (): void {
    [$company, $user] = relataStaff();

    $this->actingAs($user)
        ->post(route('orders.manual.store'), [
            'name' => 'Ama',
            'phone' => '0241234567',
            'what_they_want' => '50 A4 colour flyers',
        ])
        ->assertRedirect();

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $company->id)->first();
    expect($order)->not->toBeNull()
        ->and($order->instructions)->toContain('flyers');
});

test('staff can transition status and confirm deadline and price', function (): void {
    [$company, $user] = relataStaff();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'status' => PrintOrderStatus::NewRequest,
    ]);

    $this->actingAs($user)
        ->post(route('orders.status', $order), [
            'status' => PrintOrderStatus::UnderReview->value,
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('orders.confirm-deadline', $order), [
            'confirmed_deadline_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('orders.confirm-price', $order), [
            'quoted_amount' => 85.5,
        ])
        ->assertRedirect();

    $order->refresh();
    expect($order->status)->toBe(PrintOrderStatus::UnderReview)
        ->and((float) $order->quoted_amount)->toBe(85.5)
        ->and($order->confirmed_deadline_at)->not->toBeNull();
});

test('cross-tenant staff cannot view another shop order', function (): void {
    [$company, $user] = relataStaff();
    $other = Company::factory()->create();
    $order = PrintOrder::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($user)
        ->get(route('orders.show', $order))
        ->assertNotFound();
});
