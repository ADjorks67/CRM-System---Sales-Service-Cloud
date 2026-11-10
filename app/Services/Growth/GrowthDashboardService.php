<?php

namespace App\Services\Growth;

use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Billing\GrowthStaffBillingCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class GrowthDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function forOwner(Company $shop): array
    {
        $from = now('Africa/Accra')->startOfMonth();
        $to = now('Africa/Accra')->endOfMonth();

        $orders = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('created_at', [$from, $to])
            ->get();

        $byBranch = $orders->groupBy('branch_id')->map->count();
        $workload = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereNotNull('assigned_to_user_id')
            ->whereNotIn('status', [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value])
            ->get()
            ->groupBy('assigned_to_user_id')
            ->map->count();

        $open = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereNotIn('status', [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value]);

        $overdue = (clone $open)
            ->whereNotNull('confirmed_deadline_at')
            ->where('confirmed_deadline_at', '<', now())
            ->count();

        $awaitingProofs = OrderProof::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('status', ['pending', 'sent', 'awaiting'])
            ->count();

        $readyForCollection = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->where('status', PrintOrderStatus::ReadyForCollection->value)
            ->count();

        $outstandingBalances = (float) PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->get()
            ->sum(fn ($o) => max(0, (float) ($o->quoted_amount ?? 0) - (float) ($o->amount_paid ?? 0)));

        $paidThisMonth = (float) OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->where('recording_status', PaymentRecordingStatus::Confirmed->value)
            ->whereBetween('created_at', [$from, $to])
            ->sum('amount');

        return [
            'orders_this_month' => $orders->count(),
            'quoted_this_month' => (float) $orders->sum(fn ($o) => (float) ($o->quoted_amount ?? 0)),
            'by_branch' => $byBranch,
            'workload' => $workload,
            'open_orders' => (clone $open)->count(),
            'overdue_orders' => $overdue,
            'awaiting_proofs' => $awaitingProofs,
            'ready_for_collection' => $readyForCollection,
            'outstanding_balances_ghs' => $outstandingBalances,
            'confirmed_payments_this_month_ghs' => $paidThisMonth,
            'billing_summary' => app(GrowthStaffBillingCalculator::class)->summarize($shop),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forBranchManager(User $user): array
    {
        $query = PrintOrder::query()->with('customer');
        if ($user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        }

        return [
            'open' => (clone $query)->whereNotIn('status', [
                PrintOrderStatus::Completed->value,
                PrintOrderStatus::Cancelled->value,
            ])->latest()->limit(25)->get(),
            'due_soon' => (clone $query)->whereBetween('confirmed_deadline_at', [now(), now()->addDays(3)])
                ->orderBy('confirmed_deadline_at')->limit(25)->get(),
            'ready' => (clone $query)->where('status', PrintOrderStatus::ReadyForCollection)->latest()->limit(25)->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forDesigner(User $user): array
    {
        $mine = PrintOrder::query()
            ->with(['customer', 'proofs'])
            ->where('assigned_to_user_id', $user->id)
            ->orWhere(function ($q) use ($user): void {
                $q->where('job_type', 'design');
                if ($user->branch_id) {
                    $q->where('branch_id', $user->branch_id);
                }
            })
            ->latest()
            ->limit(40)
            ->get()
            ->unique('id');

        return [
            'jobs' => $mine,
            'awaiting_proof' => $mine->filter(fn ($o) => $o->proofs->contains(fn ($p) => $p->status === 'pending')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forProduction(User $user): array
    {
        $query = PrintOrder::query()->with('customer')
            ->whereIn('status', [
                PrintOrderStatus::Confirmed->value,
                PrintOrderStatus::Production->value,
                PrintOrderStatus::ReadyForCollection->value,
            ]);

        if ($user->branch_id) {
            $query->where(function ($q) use ($user): void {
                $q->where('branch_id', $user->branch_id)
                    ->orWhere('assigned_to_user_id', $user->id);
            });
        }

        return [
            'queue' => $query->orderBy('confirmed_deadline_at')->limit(40)->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forCashier(User $user): array
    {
        $payments = OrderPayment::query()
            ->with(['printOrder.customer'])
            ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation->value)
            ->latest()
            ->limit(40)
            ->get();

        if ($user->branch_id) {
            $payments = $payments->filter(
                fn ($p) => (int) $p->printOrder?->branch_id === (int) $user->branch_id
            )->values();
        }

        $pickups = PrintOrder::query()
            ->with('customer')
            ->where('status', PrintOrderStatus::ReadyForCollection)
            ->when($user->branch_id, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->whereDate('confirmed_deadline_at', Carbon::today('Africa/Accra'))
            ->orderBy('confirmed_deadline_at')
            ->limit(40)
            ->get();

        $balances = PrintOrder::query()
            ->with('customer')
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->whereNotNull('quoted_amount')
            ->when($user->branch_id, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderByDesc('quoted_amount')
            ->limit(40)
            ->get();

        return compact('payments', 'pickups', 'balances');
    }

    /**
     * @param  Collection<int, PrintOrder>  $orders
     */
    public function ordersToCsv(Collection $orders): string
    {
        $rows = [['Reference', 'Customer', 'Status', 'Job', 'Quoted', 'Paid', 'Deadline']];
        foreach ($orders as $order) {
            $rows[] = [
                $order->reference,
                $order->customer?->name,
                $order->status?->value ?? $order->status,
                $order->job_type,
                $order->quoted_amount,
                $order->amount_paid,
                optional($order->confirmed_deadline_at)->toDateTimeString(),
            ];
        }

        return collect($rows)
            ->map(fn (array $row) => collect($row)->map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"')->implode(','))
            ->implode("\n");
    }
}
