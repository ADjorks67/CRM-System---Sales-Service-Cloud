<?php

namespace App\Services\Messaging;

use App\Enums\PrintOrderStatus;
use App\Mail\ShopDailySummaryMail;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\OpeningHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Growth-only end-of-day summary emailed to the shop owner once per
 * shop per date, shortly after that day's closing time (shop timezone
 * Africa/Accra). Idempotent via settings['daily_summary_sent_on'] —
 * the audit log remains the record of what was sent.
 */
class DailySummaryService
{
    public const TIMEZONE = 'Africa/Accra';

    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * Send summaries for every Growth shop whose closing time has
     * passed today and which has not been summarised yet.
     */
    public function sendDueSummaries(?Carbon $now = null): int
    {
        $now = ($now ?? Carbon::now(self::TIMEZONE))->copy()->setTimezone(self::TIMEZONE);
        $sent = 0;

        Company::query()
            ->where('setup_completed', true)
            ->orderBy('id')
            ->chunkById(100, function ($companies) use ($now, &$sent): void {
                foreach ($companies as $company) {
                    if ($this->sendForShop($company, $now)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    public function sendForShop(Company $company, ?Carbon $now = null): bool
    {
        $now = ($now ?? Carbon::now(self::TIMEZONE))->copy()->setTimezone(self::TIMEZONE);
        $settings = $company->settings ?? [];

        if (empty($settings['daily_summary_enabled'])) {
            return false;
        }

        if (! $this->entitlements->hasGrowth($company)) {
            return false;
        }

        $date = $now->toDateString();
        if (($settings['daily_summary_sent_on'] ?? null) === $date) {
            return false;
        }

        $schedule = OpeningHours::forForm($settings)['schedule'];
        $dayKey = strtolower($now->format('l'));
        $day = $schedule[$dayKey] ?? ['open' => false, 'opens_at' => null, 'closes_at' => null];

        if (! ($day['open'] ?? false) || blank($day['closes_at'] ?? null)) {
            return false;
        }

        // Only send once the shop's closing time has passed today.
        if ($now->format('H:i') < (string) $day['closes_at']) {
            return false;
        }

        [$start, $end] = $this->dayBounds($now);
        $stats = $this->collectStats($company, $start, $end);

        if ($stats['orders_received'] === 0 && $stats['payments_confirmed'] === 0) {
            return false;
        }

        $recipient = trim((string) ($settings['daily_summary_recipient'] ?? ''));
        if ($recipient === '') {
            $recipient = (string) User::query()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->whereHas('role', fn ($q) => $q->where('slug', 'shop_owner'))
                ->value('email');
        }

        if ($recipient === '') {
            Log::info('Daily summary skipped: no recipient', ['company_id' => $company->id, 'date' => $date]);

            return false;
        }

        Mail::to($recipient)->queue(new ShopDailySummaryMail(
            shopName: $company->name,
            date: $now->format('l, j M Y'),
            stats: $stats,
        ));

        $settings['daily_summary_sent_on'] = $date;
        $company->forceFill(['settings' => $settings])->save();

        Log::info('Daily summary queued', ['company_id' => $company->id, 'date' => $date, 'to' => $recipient]);

        return true;
    }

    /**
     * @return array{0: Carbon, 1: Carbon} UTC bounds of the shop-local day
     */
    private function dayBounds(Carbon $now): array
    {
        $start = $now->copy()->startOfDay()->setTimezone(self::TIMEZONE);

        return [
            $start->copy()->utc(),
            $start->copy()->addDay()->utc(),
        ];
    }

    /**
     * @return array{orders_received: int, orders_completed: int, payments_confirmed: int, money_collected: float, outstanding_balance: float, branches: list<array{name: string, orders_received: int, money_collected: float}>|null}
     */
    private function collectStats(Company $company, Carbon $start, Carbon $end): array
    {
        $tenantId = $company->id;
        $inDay = fn ($query, string $column) => $query
            ->where($column, '>=', $start)
            ->where($column, '<', $end);

        $ordersReceived = $inDay(
            PrintOrder::withoutGlobalScopes()->where('tenant_id', $tenantId),
            'created_at'
        )->count();

        $ordersCompleted = $inDay(
            OrderStatusHistory::withoutGlobalScopes()->where('tenant_id', $tenantId),
            'created_at'
        )->where('to_status', PrintOrderStatus::Completed->value)->count();

        $moneyCollected = (float) $inDay(
            OrderPayment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->counted(),
            'paid_at'
        )->sum('amount');

        $outstanding = 0.0;
        PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('quoted_amount')
            ->where('status', '!=', PrintOrderStatus::Cancelled->value)
            ->get(['quoted_amount', 'amount_paid'])
            ->each(function (PrintOrder $order) use (&$outstanding): void {
                $outstanding += max(0.0, (float) $order->quoted_amount - (float) $order->amount_paid);
            });

        $branches = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(fn ($q) => $q->where('status', 'live')->orWhereNull('status'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $branchRows = null;
        if ($branches->count() > 1) {
            $branchRows = $branches->map(function (Branch $branch) use ($tenantId, $inDay): array {
                $orders = $inDay(
                    PrintOrder::withoutGlobalScopes()->where('tenant_id', $tenantId),
                    'created_at'
                )->where('branch_id', $branch->id)->count();

                $collected = (float) $inDay(
                    OrderPayment::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->counted()
                        ->whereHas('printOrder', fn ($q) => $q->withoutGlobalScopes()->where('branch_id', $branch->id)),
                    'paid_at'
                )->sum('amount');

                return [
                    'name' => $branch->name,
                    'orders_received' => $orders,
                    'money_collected' => $collected,
                ];
            })->all();
        }

        return [
            'orders_received' => $ordersReceived,
            'orders_completed' => $ordersCompleted,
            'payments_confirmed' => $inDay(
                OrderPayment::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->counted(),
                'paid_at'
            )->count(),
            'money_collected' => $moneyCollected,
            'outstanding_balance' => $outstanding,
            'branches' => $branchRows,
        ];
    }
}
