<?php

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Notifications\StaffNotificationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($this->shop);

    $this->branchA = Branch::factory()->create([
        'tenant_id' => $this->shop->id,
        'name' => 'Main',
        'is_primary' => true,
        'status' => 'live',
    ]);
    $this->branchB = Branch::factory()->create([
        'tenant_id' => $this->shop->id,
        'name' => 'East',
        'is_primary' => false,
        'status' => 'live',
    ]);

    $this->owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $this->shop->id,
    ]);
    $this->assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $this->shop->id,
        'can_decide_payments' => true,
    ]);
    $this->managerA = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
    ]);
    $this->managerB = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $this->shop->id,
        'branch_id' => $this->branchB->id,
    ]);
    $this->designer = User::factory()->withRole(RoleSlug::Designer->value)->create([
        'company_id' => $this->shop->id,
        'branch_id' => $this->branchA->id,
    ]);

    $this->otherShop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($this->otherShop);
    $this->outsider = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $this->otherShop->id,
    ]);
});

function notifyOrder(TestCase $test, ?int $branchId = null): PrintOrder
{
    return PrintOrder::factory()->create([
        'tenant_id' => $test->shop->id,
        'branch_id' => $branchId ?? $test->branchA->id,
        'status' => PrintOrderStatus::NewRequest,
    ]);
}

function kindsFor(User $user): array
{
    return $user->notifications()->get()->map(fn ($n) => $n->data['kind'] ?? null)->all();
}

test('new order notifies shop staff in the tenant but not other branches or tenants', function () {
    $order = notifyOrder($this);

    app(StaffNotificationService::class)->orderSubmitted($order);

    expect(kindsFor($this->owner))->toContain(StaffNotificationService::NEW_ORDER)
        ->and(kindsFor($this->assistant))->toContain(StaffNotificationService::NEW_ORDER)
        ->and(kindsFor($this->managerA))->toContain(StaffNotificationService::NEW_ORDER)
        ->and(kindsFor($this->designer))->toContain(StaffNotificationService::NEW_ORDER)
        ->and(kindsFor($this->managerB))->not->toContain(StaffNotificationService::NEW_ORDER)
        ->and(kindsFor($this->outsider))->toBe([]);

    $notification = $this->owner->notifications()->latest('created_at')->first();
    expect($notification->data['reference'])->toBe($order->reference)
        ->and($notification->data['url'])->toContain('/orders/'.$order->id);
});

test('payment claim notifies only users who can manage payments', function () {
    $order = notifyOrder($this);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    app(StaffNotificationService::class)->paymentClaimed($order, $payment);

    expect(kindsFor($this->owner))->toContain(StaffNotificationService::PAYMENT_CLAIM)
        ->and(kindsFor($this->assistant))->toContain(StaffNotificationService::PAYMENT_CLAIM)
        ->and(kindsFor($this->managerA))->toContain(StaffNotificationService::PAYMENT_CLAIM)
        ->and(kindsFor($this->designer))->not->toContain(StaffNotificationService::PAYMENT_CLAIM)
        ->and(kindsFor($this->outsider))->toBe([]);

    $notification = $this->owner->notifications()->latest('created_at')->first();
    expect($notification->data['url'])->toContain('/payments/'.$payment->id);
});

test('assistant without the decide flag does not get payment events', function () {
    $plainAssistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $this->shop->id,
        'can_decide_payments' => false,
    ]);
    $order = notifyOrder($this);
    $payment = OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);

    app(StaffNotificationService::class)->paymentClaimed($order, $payment);

    expect(kindsFor($plainAssistant))->not->toContain(StaffNotificationService::PAYMENT_CLAIM)
        ->and(kindsFor($this->owner))->toContain(StaffNotificationService::PAYMENT_CLAIM);
});

test('proof approval and change requests notify staff', function () {
    $order = notifyOrder($this);
    $service = app(StaffNotificationService::class);

    $service->proofApproved($order, 2);
    $service->proofChangesRequested($order, 3, 'Please make the text bigger');

    expect(kindsFor($this->owner))
        ->toContain(StaffNotificationService::PROOF_APPROVED)
        ->toContain(StaffNotificationService::PROOF_CHANGES)
        ->and(kindsFor($this->managerB))->not->toContain(StaffNotificationService::PROOF_APPROVED);
});

test('badge counts match waiting work and clear when handled', function () {
    $service = app(StaffNotificationService::class);

    expect($service->badgeCounts($this->owner))->toBe(['orders' => 0, 'payments' => 0]);

    notifyOrder($this);
    Cache::flush();
    expect($service->badgeCounts($this->owner)['orders'])->toBe(1)
        ->and($service->badgeCounts($this->managerB)['orders'])->toBe(0);

    $order = notifyOrder($this, $this->branchB->id);
    Cache::flush();
    expect($service->badgeCounts($this->owner)['orders'])->toBe(2)
        ->and($service->badgeCounts($this->managerA)['orders'])->toBe(1)
        ->and($service->badgeCounts($this->managerB)['orders'])->toBe(1);

    $payment = OrderPayment::factory()->create([
        'tenant_id' => $this->shop->id,
        'print_order_id' => $order->id,
        'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
    ]);
    Cache::flush();
    expect($service->badgeCounts($this->owner)['payments'])->toBe(1);

    $payment->forceFill(['recording_status' => PaymentRecordingStatus::Confirmed])->save();
    Cache::flush();
    expect($service->badgeCounts($this->owner)['payments'])->toBe(0);
});

test('poll endpoint returns counts and events then 304 when unchanged', function () {
    $order = notifyOrder($this);
    app(StaffNotificationService::class)->orderSubmitted($order);

    $this->actingAs($this->owner);

    $response = $this->getJson(route('notifications.poll'));
    $response->assertOk()
        ->assertJsonPath('orders', 1)
        ->assertJsonPath('unread', 1);
    expect($response->json('events.0.kind'))->toBe(StaffNotificationService::NEW_ORDER)
        ->and($response->json('events.0.open_url'))->toContain('/notifications/');

    $etag = $response->headers->get('ETag');
    expect($etag)->not->toBeNull();

    $this->withHeader('If-None-Match', $etag)
        ->getJson(route('notifications.poll'))
        ->assertStatus(304);

    // A newer event breaks the ETag.
    app(StaffNotificationService::class)->orderSubmitted($order);
    $this->withHeader('If-None-Match', $etag)
        ->getJson(route('notifications.poll'))
        ->assertOk();
});

test('poll endpoint scopes events to the signed-in user', function () {
    $order = notifyOrder($this);
    app(StaffNotificationService::class)->orderSubmitted($order);

    $this->actingAs($this->outsider)
        ->getJson(route('notifications.poll'))
        ->assertOk()
        ->assertJsonPath('unread', 0)
        ->assertJsonPath('events', []);
});

test('opening an event marks it read and mark-all clears the rest', function () {
    $order = notifyOrder($this);
    $service = app(StaffNotificationService::class);
    $service->orderSubmitted($order);
    $service->proofApproved($order, 1);

    $this->actingAs($this->owner);

    $first = $this->owner->notifications()->latest('created_at')->first();
    $this->get(route('notifications.open', $first->id))->assertRedirect();
    expect($first->fresh()->read_at)->not->toBeNull();

    $this->post(route('notifications.read-all'))->assertRedirect();
    expect($this->owner->unreadNotifications()->count())->toBe(0);
});

test('cleanup command deletes notifications older than 30 days', function () {
    $order = notifyOrder($this);
    app(StaffNotificationService::class)->orderSubmitted($order);

    $old = $this->owner->notifications()->first();
    DB::table('notifications')->where('id', $old->id)->update(['created_at' => now()->subDays(40)]);

    $fresh = $this->assistant->notifications()->first();
    expect($fresh)->not->toBeNull();

    $this->artisan('relata:notifications-cleanup')->assertSuccessful();

    expect(DB::table('notifications')->where('id', $old->id)->exists())->toBeFalse()
        ->and(DB::table('notifications')->where('id', $fresh->id)->exists())->toBeTrue();
});
