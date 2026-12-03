<?php

namespace App\Services\Insights;

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ShopInsightsService
{
    public function __construct(private readonly EntitlementService $entitlements) {}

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
     *     orders_trend: array{labels: list<string>, received: list<int>, completed: list<int>, bucket: string},
     *     by_job_type: Collection,
     *     by_payment_method: Collection,
     *     by_payment_method_amount: Collection,
     *     busiest_days: Collection,
     *     top_customers: Collection,
     *     branch_comparison: Collection
     *     orders_in_progress: int,
     *     orders_overdue: int,
     *     unassigned_orders: int,
     *     unassigned_payments: int
     * }
     */
    public function forShop(Company $shop, string $period = 'month', ?Carbon $from = null, ?Carbon $to = null, ?int $branchId = null): array
    {
        [$from, $to, $label] = $this->resolvePeriod($period, $from, $to);

        $validBranchIds = Branch::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->pluck('id');

        $ordersQuery = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('branch_id', $validBranchIds);

        if ($branchId !== null) {
            $ordersQuery->where('branch_id', $branchId);
        }

        $orders = $ordersQuery->get();

        $completed = $orders->where('status', PrintOrderStatus::Completed->value);
        $ordersTrend = $this->ordersTrend($orders, $from, $to, $period);

        $paymentsQuery = OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->whereBetween('paid_at', [$from, $to])
            ->whereHas('printOrder', function ($q) use ($shop, $validBranchIds, $branchId): void {
                $q->withoutGlobalScopes()
                    ->where('tenant_id', $shop->id)
                    ->whereIn('branch_id', $validBranchIds);

                if ($branchId !== null) {
                    $q->where('branch_id', $branchId);
                }
            });

        $moneyCollected = (float) $paymentsQuery->sum('amount');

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
        $methodQuery = OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->whereBetween('paid_at', [$from, $to])
            ->whereHas('printOrder', function ($q) use ($shop, $validBranchIds, $branchId): void {
                $q->withoutGlobalScopes()
                    ->where('tenant_id', $shop->id)
                    ->whereIn('branch_id', $validBranchIds);

                if ($branchId !== null) {
                    $q->where('branch_id', $branchId);
                }
            });

        $paymentsByMethod = $methodQuery->get()->groupBy(fn ($payment) => $payment->method?->value ?? 'unknown');
        $byMethod = $paymentsByMethod->map->count()->sortDesc();
        $byMethodAmount = $paymentsByMethod
            ->map(fn (Collection $payments) => (float) $payments->sum(fn ($payment) => (float) $payment->amount))
            ->sortDesc();

        if (! $this->entitlements->hasGrowth($shop)) {
            // Starter reports only Cash and Mobile Money rows; collected
            // totals above still include every recorded payment.
            $byMethod = $byMethod->only(['cash', 'mobile_money']);
            $byMethodAmount = $byMethodAmount->only(['cash', 'mobile_money']);
        }

        $openOrders = $orders->filter(fn (PrintOrder $order) => ! in_array(
            $order->status instanceof PrintOrderStatus ? $order->status->value : $order->status,
            [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value],
            true
        ));
        $now = Carbon::now('Africa/Accra');
        $overdueOrders = $openOrders->filter(function (PrintOrder $order) use ($now): bool {
            $deadline = $order->confirmed_deadline_at ?? $order->requested_deadline_at;

            return $deadline !== null && $deadline->lt($now->copy()->startOfDay());
        });

        $busiestDays = $orders
            ->groupBy(fn (PrintOrder $o) => $o->created_at?->timezone('Africa/Accra')->format('D') ?? '—')
            ->map->count()
            ->sortDesc();

        $customerIds = $orders->pluck('customer_id')->filter()->unique();
        $topCustomers = Customer::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('id', $customerIds)
            ->withCount(['printOrders' => function ($q) use ($shop, $from, $to, $branchId, $validBranchIds): void {
                $q->withoutGlobalScopes()
                    ->where('tenant_id', $shop->id)
                    ->whereBetween('created_at', [$from, $to])
                    ->whereIn('branch_id', $validBranchIds);

                if ($branchId !== null) {
                    $q->where('branch_id', $branchId);
                }
            }])
            ->orderByDesc('print_orders_count')
            ->limit(10)
            ->get();

        $branchComparisonQuery = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('branch_id', $validBranchIds);

        if ($branchId !== null) {
            $branchComparisonQuery->where('branch_id', $branchId);
        }

        $branchComparison = $branchComparisonQuery
            ->get(['branch_id', 'quoted_amount'])
            ->groupBy('branch_id')
            ->map(function (Collection $rows, $groupedBranchId) {
                return (object) [
                    'branch_id' => $groupedBranchId,
                    'branch' => $groupedBranchId ? Branch::withoutGlobalScopes()->find($groupedBranchId) : null,
                    'orders_count' => $rows->count(),
                    'quoted_sum' => (float) $rows->sum(fn ($row) => (float) ($row->quoted_amount ?? 0)),
                ];
            })
            ->values();

        $received = $orders->count();

        // Orders/payments whose branch is missing or does not belong to this
        // business are Unassigned: excluded from every total above and
        // reported separately instead of being silently counted.
        $unassignedOrders = (int) PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('created_at', [$from, $to])
            ->where(function ($q) use ($validBranchIds): void {
                $q->whereNull('branch_id')->orWhereNotIn('branch_id', $validBranchIds);
            })
            ->count();

        $unassignedPayments = (int) OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->whereBetween('paid_at', [$from, $to])
            ->whereDoesntHave('printOrder', fn ($q) => $q->withoutGlobalScopes()
                ->where('tenant_id', $shop->id)
                ->whereIn('branch_id', $validBranchIds))
            ->count();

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
            'orders_trend' => $ordersTrend,
            'by_job_type' => $byJob,
            'by_payment_method' => $byMethod,
            'by_payment_method_amount' => $byMethodAmount,
            'orders_in_progress' => $openOrders->count(),
            'orders_overdue' => $overdueOrders->count(),
            'unassigned_orders' => $unassignedOrders,
            'unassigned_payments' => $unassignedPayments,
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

    /**
     * @param  Collection<int, PrintOrder>  $orders
     * @return array{labels: list<string>, received: list<int>, completed: list<int>, bucket: string}
     */
    private function ordersTrend(Collection $orders, Carbon $from, Carbon $to, string $period): array
    {
        if ($to->lt($from)) {
            return ['labels' => [], 'received' => [], 'completed' => [], 'bucket' => 'day'];
        }

        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());
        $bucket = match (true) {
            $period === 'today' => 'hour',
            $period === 'custom' && $days > 180 => 'month',
            $period === 'custom' && $days > 62 => 'week',
            default => 'day',
        };

        $start = $this->trendBucket($from->copy()->timezone('Africa/Accra'), $bucket);
        $end = $this->trendBucket($to->copy()->timezone('Africa/Accra'), $bucket);
        $buckets = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $key = $this->trendBucketKey($cursor, $bucket);
            $buckets[$key] = [
                'label' => $cursor->format(match ($bucket) {
                    'hour' => 'g A',
                    'month' => 'M Y',
                    default => 'M j',
                }),
                'received' => 0,
                'completed' => 0,
            ];

            match ($bucket) {
                'hour' => $cursor->addHour(),
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
                default => $cursor->addDay(),
            };
        }

        foreach ($orders as $order) {
            if ($order->created_at === null) {
                continue;
            }

            $createdAt = $order->created_at->copy()->timezone('Africa/Accra');
            $key = $this->trendBucketKey($this->trendBucket($createdAt, $bucket), $bucket);

            if (! isset($buckets[$key])) {
                continue;
            }

            $buckets[$key]['received']++;

            if ($order->status === PrintOrderStatus::Completed || $order->status === PrintOrderStatus::Completed->value) {
                $buckets[$key]['completed']++;
            }
        }

        return [
            'labels' => array_column($buckets, 'label'),
            'received' => array_column($buckets, 'received'),
            'completed' => array_column($buckets, 'completed'),
            'bucket' => $bucket,
        ];
    }

    private function trendBucket(Carbon $date, string $bucket): Carbon
    {
        return match ($bucket) {
            'hour' => $date->startOfHour(),
            'week' => $date->startOfWeek(Carbon::MONDAY),
            'month' => $date->startOfMonth(),
            default => $date->startOfDay(),
        };
    }

    private function trendBucketKey(Carbon $date, string $bucket): string
    {
        return $date->format(match ($bucket) {
            'hour' => 'Y-m-d H',
            'week' => 'o-W',
            'month' => 'Y-m',
            default => 'Y-m-d',
        });
    }
}
