<?php

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Mail\ShopDailySummaryMail;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\OrderStatusHistory;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    app(PlanCatalog::class)->syncFromConfig();
    Mail::fake();
});

function summaryShop(bool $growth = true, array $settings = []): array
{
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'slug' => 'summary-'.fake()->unique()->lexify('????'),
        'settings' => $settings + ['daily_summary_enabled' => true],
    ]);

    $plan = Plan::query()->where('code', $growth ? 'growth' : 'starter')->firstOrFail();
    Subscription::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(30),
    ]);

    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $shop->id,
        'email' => 'owner@example.com',
    ]);

    return [$shop, $owner];
}

/** Monday 2026-12-07 — inside the default Mon–Sat 08:00–18:00 schedule. */
function summaryDayData(Company $shop, ?Branch $branch = null): void
{
    $day = Carbon::parse('2026-12-07 10:00', 'Africa/Accra');

    $customer = Customer::factory()->create(['tenant_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branch?->id,
        'customer_id' => $customer->id,
        'quoted_amount' => 80,
        'amount_paid' => 0,
        'status' => 'confirmed',
    ]);
    $order->forceFill(['created_at' => $day])->save();

    OrderStatusHistory::query()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'to_status' => 'completed',
        'note' => 'Completed',
    ])->forceFill(['created_at' => $day])->save();

    $payment = OrderPayment::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'amount' => 50,
        'recording_status' => 'recorded',
        'paid_at' => $day,
    ]);
    $payment->forceFill(['created_at' => $day, 'paid_at' => $day])->save();

    // Outstanding balance: quoted 80, paid column still 0 in fixture.
    $order->forceFill(['amount_paid' => 50])->save();
}

test('growth owner gets one queued daily summary after close with correct totals', function (): void {
    [$shop, $owner] = summaryShop();
    summaryDayData($shop);

    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-07 18:30'])->assertSuccessful();

    Mail::assertQueued(ShopDailySummaryMail::class, function (ShopDailySummaryMail $mail) use ($owner, $shop): bool {
        return $mail->hasTo($owner->email)
            && $mail->shopName === $shop->name
            && $mail->stats['orders_received'] === 1
            && $mail->stats['orders_completed'] === 1
            && $mail->stats['payments_confirmed'] === 1
            && $mail->stats['money_collected'] === 50.0
            && $mail->stats['outstanding_balance'] === 30.0
            && $mail->stats['branches'] === null;
    });

    // Idempotent: a second run the same day sends nothing more.
    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-07 19:00'])->assertSuccessful();
    Mail::assertQueuedTimes(ShopDailySummaryMail::class, 1);
});

test('summary includes branch rows when the shop has multiple branches', function (): void {
    [$shop, $owner] = summaryShop();
    $branchA = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'Osu', 'is_primary' => true]);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'Accra Mall']);
    summaryDayData($shop, $branchB);

    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-07 18:30'])->assertSuccessful();

    Mail::assertQueued(ShopDailySummaryMail::class, function (ShopDailySummaryMail $mail): bool {
        $names = array_column($mail->stats['branches'] ?? [], 'name');

        return in_array('Osu', $names, true)
            && in_array('Accra Mall', $names, true);
    });
});

test('summary is skipped on closed days and empty days', function (): void {
    [$shop] = summaryShop();
    summaryDayData($shop);

    // Sunday 2026-12-06 — closed in the default schedule.
    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-06 19:00'])->assertSuccessful();
    Mail::assertNothingQueued();

    // Tuesday 2026-12-08 — open, but no orders or payments that day.
    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-08 19:00'])->assertSuccessful();
    Mail::assertNothingQueued();
});

test('summary is never sent for starter shops', function (): void {
    [$shop] = summaryShop(growth: false);
    summaryDayData($shop);

    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-07 18:30'])->assertSuccessful();
    Mail::assertNothingQueued();
});

test('summary waits for closing time and honours a custom recipient', function (): void {
    [$shop] = summaryShop(settings: [
        'daily_summary_enabled' => true,
        'daily_summary_recipient' => 'reports@example.com',
    ]);
    summaryDayData($shop);

    // Before close: nothing.
    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-07 17:59'])->assertSuccessful();
    Mail::assertNothingQueued();

    $this->artisan('relata:daily-summaries', ['--at' => '2026-12-07 18:00'])->assertSuccessful();
    Mail::assertQueued(ShopDailySummaryMail::class, fn (ShopDailySummaryMail $mail): bool => $mail->hasTo('reports@example.com'));
});
