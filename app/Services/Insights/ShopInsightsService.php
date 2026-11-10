<?php

namespace App\Services\Insights;

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ShopInsightsService
{
    /**
     * @return array{
     *     period_label: string,
     *     from: Carbon,
     *     to: Carbon,
     *     orders_received: int,
     *     orders_completed: int,
     *     money_collected: float,
     *     quoted_value: float,
     *     outstanding: float,
     *     average_order_value: float,
     *     on_time_rate: float|null,
     *     by_job_type: Collection,
     *     by_payment_method: Collection,
     *     busiest_days: Collection,
     *     top_customers: Collection,
     *     branch_comparison: Collection
     * }
     */
    public function forShop(Company $shop, string $period = 'month', ?Carbon $from = null, ?Carbon $to = null): array
    {
        [$from, $to, $label] = $this->resolvePeriod($period, $from, $to);

        $orders = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('created_at', [$from, $to])
            ->get();

        $completed = $orders->where('status', PrintOrderStatus::Completed->value);

        $moneyCollected = (float) OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->where('recording_status', PaymentRecordingStatus::Confirmed->value)
            ->whereBetween('paid_at', [$from, $to])
            ->sum('amount');

        $quoted = (float) $orders->sum(fn (PrintOrder $o) => (float) ($o->quoted_amount ?? 0));
        $outstanding = (float) $orders->sum(function (PrintOrder $o): float {
            if ($o->quoted_amount === null) {
                return 0.0;
            }

            return max(0, (float) $o->quoted_amount - (float) $o->amount_paid);
        });

        $onTimeEligible = $completed->filter(fn (PrintOrder $o) => $o->confirmed_deadline_at !== null);
        $onTime = $onTimeEligible->filter(function (PrintOrder $o): bool {
            $completedAt = $o->updated_at;

            return $completedAt !== null && $completedAt->lte($o->confirmed_deadline_at);
        });

        $byJob = $orders->groupBy('job_type')->map->count()->sortDesc();
        $byMethod = OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->where('recording_status', PaymentRecordingStatus::Confirmed->value)
            ->whereBetween('paid_at', [$from, $to])
            ->get()
            ->groupBy(fn ($p) => $p->method?->value ?? 'unknown')
            ->map->count()
            ->sortDesc();

        $busiestDays = $orders
            ->groupBy(fn (PrintOrder $o) => $o->created_at?->timezone('Africa/Accra')->format('D') ?? '—')
            ->map->count()
            ->sortDesc();

        $customerIds = $orders->pluck('customer_id')->filter()->unique();
        $topCustomers = Customer::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('id', $customerIds)
            ->withCount(['printOrders' => function ($q) use ($shop, $from, $to): void {
                $q->withoutGlobalScopes()
                    ->where('tenant_id', $shop->id)
                    ->whereBetween('created_at', [$from, $to]);
            }])
            ->orderByDesc('print_orders_count')
            ->limit(10)
            ->get();

        $branchComparison = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('created_at', [$from, $to])
            ->get(['branch_id', 'quoted_amount'])
            ->groupBy('branch_id')
            ->map(function (Collection $rows, $branchId) {
                return (object) [
                    'branch_id' => $branchId,
                    'branch' => $branchId ? Branch::withoutGlobalScopes()->find($branchId) : null,
                    'orders_count' => $rows->count(),
                    'quoted_sum' => (float) $rows->sum(fn ($row) => (float) ($row->quoted_amount ?? 0)),
                ];
            })
            ->values();

        $received = $orders->count();

        return [
            'period_label' => $label,
            'from' => $from,
            'to' => $to,
            'orders_received' => $received,
            'orders_completed' => $completed->count(),
            'money_collected' => $moneyCollected,
            'quoted_value' => $quoted,
            'outstanding' => $outstanding,
            'average_order_value' => $received > 0 ? round($quoted / $received, 2) : 0.0,
            'on_time_rate' => $onTimeEligible->count() > 0
                ? round(($onTime->count() / $onTimeEligible->count()) * 100, 1)
                : null,
            'by_job_type' => $byJob,
            'by_payment_method' => $byMethod,
            'busiest_days' => $busiestDays,
            'top_customers' => $topCustomers,
            'branch_comparison' => $branchComparison,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolvePeriod(string $period, ?Carbon $from, ?Carbon $to): array
    {
        $now = Carbon::now('Africa/Accra');

        return match ($period) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'Today'],
            'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek(), 'This week'],
            'custom' => [
                ($from?->copy()->timezone('Africa/Accra')->startOfDay()) ?? $now->copy()->startOfMonth(),
                ($to?->copy()->timezone('Africa/Accra')->endOfDay()) ?? $now->copy()->endOfDay(),
                'Custom range',
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), 'This month'],
        };
    }
}
