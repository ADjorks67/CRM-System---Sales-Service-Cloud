<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\PriceListItem;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('today count cards link to matching filtered lists and exclude closed orders from deadline counts', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $today = now('Africa/Accra')->startOfDay();

    $createOrder = fn (string $reference, PrintOrderStatus $status, array $attributes = []): PrintOrder => PrintOrder::factory()->create(array_merge([
        'tenant_id' => $shop->id,
        'status' => $status,
        'payment_status' => 'paid',
        'requested_deadline_at' => null,
        'confirmed_deadline_at' => null,
        'reference' => $reference,
    ], $attributes));

    $createOrder('RL-NEW1', PrintOrderStatus::NewRequest);
    $createOrder('RL-NEW2', PrintOrderStatus::UnderReview);
    $createOrder('RL-OVERDUE', PrintOrderStatus::Confirmed, ['requested_deadline_at' => $today->copy()->subDay()]);
    $createOrder('RL-DUE', PrintOrderStatus::Confirmed, ['confirmed_deadline_at' => $today->copy()->setTime(15, 0)]);
    $createOrder('RL-UPCOMING', PrintOrderStatus::Confirmed, ['requested_deadline_at' => $today->copy()->addDays(2)]);
    $createOrder('RL-AWAITING', PrintOrderStatus::NeedsInformation);
    $createOrder('RL-PRODUCTION', PrintOrderStatus::Production);
    $createOrder('RL-READY', PrintOrderStatus::ReadyForCollection);
    $createOrder('RL-OUTSTANDING', PrintOrderStatus::Confirmed, [
        'payment_status' => 'unpaid',
        'quoted_amount' => 200,
    ]);
    $createOrder('RL-COMPLETED-OVERDUE', PrintOrderStatus::Completed, ['requested_deadline_at' => $today->copy()->subDay()]);
    $createOrder('RL-CANCELLED-OVERDUE', PrintOrderStatus::Cancelled, ['requested_deadline_at' => $today->copy()->subDay()]);

    $otherShop = Company::factory()->create();
    PrintOrder::factory()->create([
        'tenant_id' => $otherShop->id,
        'status' => PrintOrderStatus::Confirmed,
        'payment_status' => 'unpaid',
        'requested_deadline_at' => $today->copy()->subDay(),
        'quoted_amount' => 999,
        'reference' => 'RL-OTHER-TENANT',
    ]);

    $todayResponse = $this->actingAs($owner)->get(route('today'));
    $todayResponse->assertOk()
        ->assertSee('New orders', false)
        ->assertSee('Overdue', false)
        ->assertSee('Due today', false)
        ->assertSee('Upcoming', false)
        ->assertSee('Awaiting customer', false)
        ->assertSee('In production', false)
        ->assertSee('Ready', false)
        ->assertSee('Outstanding balances', false)
        ->assertViewHas('overdue', 1)
        ->assertViewHas('dueToday', 1)
        ->assertViewHas('upcoming', 1)
        ->assertViewHas('newRequestCount', 2)
        ->assertViewHas('money', fn (array $money): bool => $money['quoted'] === 200.0)
        ->assertDontSee('RL-OVERDUE')
        ->assertDontSee('RL-OTHER-TENANT')
        ->assertSee('Follow-up reminders')
        ->assertDontSee('Recent orders');

    foreach ([
        'new' => 2,
        'overdue' => 1,
        'due_today' => 1,
        'upcoming' => 1,
        'awaiting_customer' => 1,
        'in_production' => 1,
        'ready' => 1,
    ] as $filter => $expectedCount) {
        $this->actingAs($owner)
            ->get(route('orders.index', ['filter' => $filter]))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders): bool => $orders->total() === $expectedCount);
    }

    $this->actingAs($owner)
        ->get(route('payments.record.orders'))
        ->assertOk()
        ->assertViewHas('orders', fn ($orders): bool => $orders->total() === 1)
        ->assertSee('RL-OUTSTANDING')
        ->assertDontSee('RL-CANCELLED-OVERDUE');
});

test('today shows one all clear message and hides finish setup after all five items are complete', function (): void {
    $shop = Company::factory()->create([
        'slug' => 'ready-shop',
        'setup_completed' => true,
        'settings' => [
            'opening_hours' => 'Mon-Fri 9am-5pm',
            'momo_number' => '0241234567',
        ],
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    PriceListItem::create([
        'tenant_id' => $shop->id,
        'job_type' => 'document_printing',
        'label' => 'Document printing',
        'unit_price' => 1,
        'unit' => 'page',
        'is_active' => true,
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($owner)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('All clear: nothing needs attention right now')
        ->assertDontSee('Finish setup');
});
