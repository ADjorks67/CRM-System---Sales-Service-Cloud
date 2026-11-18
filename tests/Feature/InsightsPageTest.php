<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Insights\ShopInsightsService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('shop owner can view insights totals', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    PrintOrder::factory()->count(2)->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 40,
    ]);

    $this->actingAs($owner)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertSee('Insights', false)
        ->assertSee('Orders received', false)
        ->assertSee('Orders received and completed', false)
        ->assertSee('data-crm-chart="bar"', false)
        ->assertSee('"label":"Received"', false)
        ->assertSee('Job types', false)
        ->assertSee('Payment methods', false)
        ->assertSee('Key figures', false)
        ->assertDontSee('Growth dashboard', false)
        ->assertDontSee('Saved report presets', false)
        ->assertDontSee('Export orders CSV', false);
});

test('order trend shows period orders by received date and completion status', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $receivedDay = Carbon::now('Africa/Accra')->startOfMonth()->addDays(2)->setTime(10, 0);
    $otherDay = $receivedDay->copy()->addDay();

    foreach ([
        [PrintOrderStatus::NewRequest, $receivedDay],
        [PrintOrderStatus::Completed, $receivedDay->copy()->addHour()],
        [PrintOrderStatus::Completed, $otherDay],
    ] as [$status, $createdAt]) {
        $order = PrintOrder::factory()->create([
            'tenant_id' => $shop->id,
            'status' => $status,
        ]);
        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
    }

    $otherShopOrder = PrintOrder::factory()->create([
        'tenant_id' => Company::factory()->create()->id,
        'status' => PrintOrderStatus::Completed,
    ]);
    $otherShopOrder->forceFill(['created_at' => $receivedDay, 'updated_at' => $receivedDay])->save();

    $trend = app(ShopInsightsService::class)->forShop($shop, 'month')['orders_trend'];
    $receivedDayIndex = array_search($receivedDay->format('M j'), $trend['labels'], true);
    $otherDayIndex = array_search($otherDay->format('M j'), $trend['labels'], true);

    expect($otherDayIndex)->not->toBeFalse();

    expect($trend['bucket'])->toBe('day')
        ->and($receivedDayIndex)->not->toBeFalse()
        ->and($trend['received'][$receivedDayIndex])->toBe(2)
        ->and($trend['completed'][$receivedDayIndex])->toBe(1)
        ->and($trend['received'][$otherDayIndex])->toBe(1)
        ->and($trend['completed'][$otherDayIndex])->toBe(1);
});

test('shop assistant cannot view insights', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);

    $this->actingAs($assistant)
        ->get(route('insights.index'))
        ->assertForbidden();
});

test('weekly report presents existing starter data and excludes unverified payment claims', function () {
    $shop = Company::factory()->create(['name' => 'Weekly Press', 'setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $completed = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Completed,
        'job_type' => 'business_cards',
        'quoted_amount' => 100,
        'amount_paid' => 50,
        'requested_deadline_at' => now()->addDay(),
    ]);

    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $completed->id,
        'amount' => 50,
        'method' => PaymentMethod::Cash,
        'recording_status' => PaymentRecordingStatus::Confirmed,
        'paid_at' => now(),
    ]);
    OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $completed->id,
        'amount' => 25,
        'method' => PaymentMethod::MobileMoney,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
        'paid_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get(route('insights.weekly'))
        ->assertOk()
        ->assertSee('Weekly Business Summary')
        ->assertSee('Weekly Press')
        ->assertSee('Popular job types')
        ->assertSee('Business cards')
        ->assertSee('Currently completed')
        ->assertSee('Collected payments')
        ->assertSee('Customer payment claims awaiting review are excluded')
        ->assertSee('Print / Save as PDF')
        ->assertDontSee('GH₵ 75.00');
});

test('growth branch manager can view branch-scoped insights', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
    ]);
    $branch = Branch::factory()->create([
        'tenant_id' => $shop->id,
        'is_primary' => true,
        'status' => 'live',
    ]);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branch->id,
    ]);

    PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch->id,
        'quoted_amount' => 50,
        'amount_paid' => 10,
    ]);

    $this->actingAs($manager)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertSee('Orders received', false);
});
