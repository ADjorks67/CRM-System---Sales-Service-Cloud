<?php

namespace App\Http\Controllers;

use App\Enums\PrintOrderStatus;
use App\Models\PrintOrder;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class TodayDashboardController extends Controller
{
    public function __invoke(): View
    {
        $todayStart = Carbon::today();
        $todayEnd = Carbon::today()->endOfDay();
        $upcomingEnd = Carbon::today()->addDays(7)->endOfDay();

        $dueToday = PrintOrder::query()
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

        $overdue = PrintOrder::query()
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

        $upcoming = PrintOrder::query()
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

        $awaitingCustomer = PrintOrder::query()
            ->with('customer')
            ->whereIn('status', [
                PrintOrderStatus::NeedsInformation->value,
                PrintOrderStatus::AwaitingApproval->value,
            ])
            ->latest()
            ->limit(25)
            ->get();

        $ready = PrintOrder::query()
            ->with('customer')
            ->where('status', PrintOrderStatus::ReadyForCollection)
            ->latest()
            ->limit(25)
            ->get();

        $outstanding = PrintOrder::query()
            ->with('customer')
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->whereNotNull('quoted_amount')
            ->where('quoted_amount', '>', 0)
            ->orderByDesc('quoted_amount')
            ->limit(25)
            ->get();

        return view('today.index', [
            'dueToday' => $dueToday,
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'awaitingCustomer' => $awaitingCustomer,
            'ready' => $ready,
            'outstanding' => $outstanding,
            'newRequestCount' => PrintOrder::query()->where('status', PrintOrderStatus::NewRequest)->count(),
        ]);
    }
}
