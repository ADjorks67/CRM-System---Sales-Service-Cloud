<?php

namespace App\Http\Controllers;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Models\CustomerReminder;
use App\Models\PriceListItem;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use App\Support\OpeningHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class TodayDashboardController extends Controller
{
    public function __invoke(Request $request, EntitlementService $entitlements): View|RedirectResponse
    {
        $user = $request->user();
        if ($user?->hasRole(RoleSlug::Designer)) {
            $entitlements->assertGrowth($user->company);

            return redirect()->route('growth.design');
        }
        if ($user?->hasRole(RoleSlug::Production)) {
            $entitlements->assertGrowth($user->company);

            return redirect()->route('growth.production');
        }
        if ($user?->hasRole(RoleSlug::Cashier)) {
            $entitlements->assertGrowth($user->company);

            return redirect()->route('growth.cashier');
        }

        $todayStart = Carbon::today();
        $todayEnd = Carbon::today()->endOfDay();
        $upcomingEnd = Carbon::today()->addDays(7)->endOfDay();
        $branchId = $user?->hasRole(RoleSlug::BranchManager)
            ? $user->branch_id
            : ($user?->isShopOwner() ? session(BranchSwitchController::SESSION_KEY) : null);

        abort_if($user?->hasRole(RoleSlug::BranchManager) && $branchId === null, 403);

        $scoped = function (Builder $query) use ($branchId): Builder {
            if ($branchId) {
                $query->where('branch_id', (int) $branchId);
            }

            return $query;
        };

        $dueToday = $scoped(PrintOrder::query())
            ->with('customer')
            ->where(function ($q) use ($todayStart, $todayEnd): void {
                $q->whereBetween('confirmed_deadline_at', [$todayStart, $todayEnd])
                    ->orWhere(function ($inner) use ($todayStart, $todayEnd): void {
                        $inner->whereNull('confirmed_deadline_at')
                            ->whereBetween('requested_deadline_at', [$todayStart, $todayEnd]);
                    });
            })
            ->orderBy('confirmed_deadline_at')
            ->orderBy('requested_deadline_at')
            ->limit(25)
            ->get();

        $overdue = $scoped(PrintOrder::query())
            ->with('customer')
            ->whereNotIn('status', [
                PrintOrderStatus::Completed->value,
                PrintOrderStatus::Cancelled->value,
            ])
            ->where(function ($q) use ($todayStart): void {
                $q->where('confirmed_deadline_at', '<', $todayStart)
                    ->orWhere(function ($inner) use ($todayStart): void {
                        $inner->whereNull('confirmed_deadline_at')
                            ->where('requested_deadline_at', '<', $todayStart);
                    });
            })
            ->orderBy('confirmed_deadline_at')
            ->limit(25)
            ->get();

        $upcoming = $scoped(PrintOrder::query())
            ->with('customer')
            ->whereNotIn('status', [
                PrintOrderStatus::Completed->value,
                PrintOrderStatus::Cancelled->value,
            ])
            ->where(function ($q) use ($todayEnd, $upcomingEnd): void {
                $q->whereBetween('confirmed_deadline_at', [$todayEnd, $upcomingEnd])
                    ->orWhere(function ($inner) use ($todayEnd, $upcomingEnd): void {
                        $inner->whereNull('confirmed_deadline_at')
                            ->whereBetween('requested_deadline_at', [$todayEnd, $upcomingEnd]);
                    });
            })
            ->orderBy('confirmed_deadline_at')
            ->limit(25)
            ->get();

        $awaitingCustomer = $scoped(PrintOrder::query())
            ->with('customer')
            ->whereIn('status', [
                PrintOrderStatus::NeedsInformation->value,
                PrintOrderStatus::AwaitingApproval->value,
            ])
            ->latest()
            ->limit(25)
            ->get();

        $inProduction = $scoped(PrintOrder::query())
            ->with('customer')
            ->where('status', PrintOrderStatus::Production)
            ->latest()
            ->limit(25)
            ->get();

        $ready = $scoped(PrintOrder::query())
            ->with('customer')
            ->where('status', PrintOrderStatus::ReadyForCollection)
            ->latest()
            ->limit(25)
            ->get();

        $outstanding = $scoped(PrintOrder::query())
            ->with('customer')
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->whereNotNull('quoted_amount')
            ->where('quoted_amount', '>', 0)
            ->orderByDesc('quoted_amount')
            ->limit(25)
            ->get();

        $recent = $scoped(PrintOrder::query())
            ->with('customer')
            ->latest()
            ->limit(10)
            ->get();

        $quotedRows = $scoped(PrintOrder::query())
            ->whereNotNull('quoted_amount')
            ->get(['quoted_amount', 'amount_paid']);

        $quotedTotal = (float) $quotedRows->sum(fn ($row) => (float) $row->quoted_amount);
        $receivedTotal = (float) $scoped(PrintOrder::query())->sum('amount_paid');
        $outstandingTotal = (float) $quotedRows->sum(
            fn ($row) => max(0, (float) $row->quoted_amount - (float) $row->amount_paid)
        );

        $moneyMetrics = [
            'quoted' => $quotedTotal,
            'received' => $receivedTotal,
            'outstanding' => $outstandingTotal,
        ];

        $company = auth()->user()?->company;
        $settings = $company?->settings ?? [];
        $hasPrices = $company
            ? PriceListItem::withoutGlobalScopes()->where('tenant_id', $company->id)->where('is_active', true)->exists()
            : false;

        $checklist = [
            'order_link' => filled($company?->slug) && (bool) $company?->setup_completed,
            'hours' => OpeningHours::isConfigured($settings),
            'payment' => filled($settings['momo_number'] ?? null),
            'prices' => $hasPrices,
        ];

        $reminderQuery = CustomerReminder::query()
            ->with('customer')
            ->whereNull('completed_at')
            ->where(function ($q) use ($todayEnd): void {
                $q->whereNull('due_at')->orWhere('due_at', '<=', $todayEnd);
            })
            ->orderBy('due_at')
            ->limit(25);
        if ($branchId !== null) {
            $reminderQuery->whereHas('customer.printOrders', fn ($q) => $q->where('branch_id', $branchId));
        }
        $reminders = $reminderQuery->get();

        return view('today.index', [
            'dueToday' => $dueToday,
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'awaitingCustomer' => $awaitingCustomer,
            'inProduction' => $inProduction,
            'ready' => $ready,
            'outstanding' => $outstanding,
            'recent' => $recent,
            'reminders' => $reminders,
            'money' => $moneyMetrics,
            'newRequestCount' => $scoped(PrintOrder::query())->where('status', PrintOrderStatus::NewRequest)->count(),
            'checklist' => $checklist,
            'orderUrl' => $company?->slug ? route('public.orders.create', $company->slug) : null,
        ]);
    }
}
