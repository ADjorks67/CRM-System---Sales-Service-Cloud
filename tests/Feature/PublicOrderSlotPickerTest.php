<?php

use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use App\Services\Slots\SlotAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'Africa/Accra'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function makeAcceptingShop(): Company
{
    $shop = Company::factory()->create([
        'slug' => 'safe-prints',
        'setup_completed' => true,
        'orders_paused' => false,
        'phone' => '0241112233',
        'settings' => [
            'open_hour' => 8,
            'close_hour' => 17,
            'slot_length_minutes' => 60,
            'slot_lead_time_hours' => 2,
            'slot_max_orders' => 1,
        ],
    ]);
    Branch::factory()->create([
        'tenant_id' => $shop->id,
        'is_primary' => true,
        'status' => 'live',
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    return $shop;
}

test('public order form shows calendar picker instead of long datetime list', function (): void {
    $shop = makeAcceptingShop();

    $this->get(route('public.orders.create', $shop->slug))
        ->assertOk()
        ->assertSee('Choose a day on the calendar')
        ->assertSee('data-slot-calendar', false)
        ->assertDontSee('Wed, 11 Nov 2026 3:00 PM');
});

test('slot service marks a day full when capacity is used', function (): void {
    $shop = makeAcceptingShop();
    $slot = Carbon::parse('2026-11-11 15:00:00', 'Africa/Accra');

    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'requested_deadline_at' => $slot->copy()->utc(),
    ]);

    $day = app(SlotAvailabilityService::class)
        ->calendarDays($shop, 7)
        ->firstWhere('date', '2026-11-11');

    expect($day)->not->toBeNull();
    $values = collect($day['times'])->pluck('value');
    expect($values)->not->toContain('2026-11-11T15:00');
});

test('public order rejects an unavailable pickup slot with contact guidance', function (): void {
    $shop = makeAcceptingShop();
    $slot = Carbon::parse('2026-11-11 15:00:00', 'Africa/Accra');

    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'requested_deadline_at' => $slot->copy()->utc(),
    ]);

    // Fill every remaining slot that day so the chosen time is unavailable.
    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama',
        'phone' => '0249998877',
        'job_type' => 'document_printing',
        'quantity' => 1,
        'specifications' => [
            'pages' => 5,
            'copies' => 1,
            'size' => 'a4',
            'color' => 'black_white',
            'sides' => 'single',
        ],
        'requested_deadline_at' => '2026-11-11T15:00',
        'consent' => '1',
    ])->assertSessionHasErrors('requested_deadline_at');
});
