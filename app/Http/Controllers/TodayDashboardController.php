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
use Illuminate\Support\Facades\DB;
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

        $todayStart = Carbon::now('Africa/Accra')->startOfDay();
        $todayEnd = $todayStart->copy()->endOfDay();
        $upcomingStart = $todayStart->copy()->addDay();
        $upcomingEnd = $todayStart->copy()->addDays(7)->endOfDay();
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

        $activeStatuses = [
            PrintOrderStatus::Completed->value,
            PrintOrderStatus::Cancelled->value,
        ];

        $dueToday = $scoped(PrintOrder::query())
            ->whereNotIn('status', $activeStatuses)
            ->where(function ($q) use ($todayStart, $todayEnd): void {
                $q->whereBetween('confirmed_deadline_at', [$todayStart, $todayEnd])
                    ->orWhere(function ($inner) use ($todayStart, $todayEnd): void {
                        $inner->whereNull('confirmed_deadline_at')
                            ->whereBetween('requested_deadline_at', [$todayStart, $todayEnd]);
                    });
            })
            ->count();

        $overdue = $scoped(PrintOrder::query())
            ->whereNotIn('status', $activeStatuses)
            ->where(function ($q) use ($todayStart): void {
                $q->where('confirmed_deadline_at', '<', $todayStart)
                    ->orWhere(function ($inner) use ($todayStart): void {
                        $inner->whereNull('confirmed_deadline_at')
                            ->where('requested_deadline_at', '<', $todayStart);
                    });
            })
            ->count();

        $upcoming = $scoped(PrintOrder::query())
            ->whereNotIn('status', $activeStatuses)
            ->where(function ($q) use ($upcomingStart, $upcomingEnd): void {
                $q->whereBetween('confirmed_deadline_at', [$upcomingStart, $upcomingEnd])
                    ->orWhere(function ($inner) use ($upcomingStart, $upcomingEnd): void {
                        $inner->whereNull('confirmed_deadline_at')
                            ->whereBetween('requested_deadline_at', [$upcomingStart, $upcomingEnd]);
                    });
            })
            ->count();

        $awaitingCustomer = $scoped(PrintOrder::query())
            ->where('status', PrintOrderStatus::NeedsInformation->value)
            ->count();

        $inProduction = $scoped(PrintOrder::query())
            ->where('status', PrintOrderStatus::Production)
            ->count();

        $ready = $scoped(PrintOrder::query())
            ->where('status', PrintOrderStatus::ReadyForCollection)
            ->count();

        $outstandingCount = $scoped(PrintOrder::query())
            ->where('status', '!=', PrintOrderStatus::Cancelled->value)
            ->whereNotNull('quoted_amount')
            ->whereColumn('quoted_amount', '>', 'amount_paid')
            ->count();

        $quotedTotal = (float) $scoped(PrintOrder::query())
            ->whereNotNull('quoted_amount')
            ->sum('quoted_amount');
        $receivedTotal = (float) $scoped(PrintOrder::query())->sum('amount_paid');
        $outstandingTotal = (float) $scoped(PrintOrder::query())
            ->whereNotNull('quoted_amount')
            ->sum(DB::raw('CASE WHEN quoted_amount > amount_paid THEN quoted_amount - amount_paid ELSE 0 END'));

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
            'poster' => filled($company?->slug),
        ];

        $setupCompletedCount = count(array_filter($checklist));

        $reminderQuery = CustomerReminder::query()
            ->with('customer')
            ->whereNull('completed_at')
            ->where(function (Builder $query) use ($todayEnd): void {
                $query->whereNull('due_at')->orWhere('due_at', '<=', $todayEnd);
            })
            ->orderBy('due_at')
            ->limit(25);
        if ($branchId !== null) {
            $reminderQuery->whereHas('customer.printOrders', fn (Builder $query) => $query->where('branch_id', $branchId));
        }

        return view('today.index', [
            'dueToday' => $dueToday,
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'awaitingCustomer' => $awaitingCustomer,
            'inProduction' => $inProduction,
            'ready' => $ready,
            'money' => $moneyMetrics,
            'newRequestCount' => $scoped(PrintOrder::query())->whereIn('status', [
                PrintOrderStatus::NewRequest->value,
                PrintOrderStatus::UnderReview->value,
            ])->count(),
            'outstandingCount' => $outstandingCount,
            'setupCompletedCount' => $setupCompletedCount,
            'setupTotalCount' => count($checklist),
            'checklist' => $checklist,
            'reminders' => $reminderQuery->get(),
            'orderUrl' => $company?->slug ? route('public.orders.create', $company->slug) : null,
        ]);
    }
}
