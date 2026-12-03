<?php

namespace App\Http\Controllers\History;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Orders\ManualOrderService;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly ActiveBranch $activeBranch,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHistory($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'customer_id' => ['nullable', 'integer'],
        ]);

        $completedOrders = function (Builder $query) use ($user, $filters): Builder {
            $this->scopeCompletedOrders($query, $user);

            return $query
                ->when(isset($filters['date_from']), fn (Builder $orders) => $orders->whereHas('statusHistories', fn (Builder $events) => $events->where('to_status', PrintOrderStatus::Completed->value)->whereDate('created_at', '>=', $filters['date_from'])))
                ->when(isset($filters['date_to']), fn (Builder $orders) => $orders->whereHas('statusHistories', fn (Builder $events) => $events->where('to_status', PrintOrderStatus::Completed->value)->whereDate('created_at', '<=', $filters['date_to'])));
        };

        $customers = Customer::query()
            ->whereHas('printOrders', $completedOrders)
            ->when(isset($filters['customer_id']), fn (Builder $query) => $query->whereKey($filters['customer_id']))
            ->when(isset($filters['q']), function (Builder $query) use ($filters, $completedOrders): void {
                $search = $filters['q'];
                $query->where(function (Builder $customers) use ($search, $completedOrders): void {
                    $customers->where('name', 'ilike', "%{$search}%")
                        ->orWhere('phone', 'ilike', "%{$search}%")
                        ->orWhere('phone_normalized', 'ilike', "%{$search}%")
                        ->orWhereHas('printOrders', fn (Builder $orders) => $completedOrders($orders)->where(fn (Builder $matchingOrders) => $matchingOrders->where('reference', 'ilike', "%{$search}%")->orWhere('job_type', 'ilike', "%{$search}%")));
                });
            })
            ->withCount(['printOrders as completed_orders_count' => $completedOrders])
            ->addSelect([
                'latest_completed_reference' => PrintOrder::query()
                    ->select('reference')
                    ->whereColumn('print_orders.customer_id', 'customers.id')
                    ->tap(fn (Builder $orders) => $completedOrders($orders))
                    ->orderByDesc('id')
                    ->limit(1),
            ])
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('history.index', compact('customers'));
    }

    public function showOrder(Request $request, PrintOrder $order): View
    {
        $user = $request->user();
        $this->authorizeHistory($user);
        $order = $this->scopeCompletedOrders(PrintOrder::query(), $user)
            ->whereKey($order->id)
            ->with([
                'customer',
                'branch',
                'assignedTo',
                'files',
                'statusHistories' => fn ($query) => $query->with('changedBy')->oldest(),
                'payments.recordedBy',
                'payments.histories' => fn ($query) => $query->with('changedBy')->oldest(),
            ])
            ->firstOrFail();

        return view('history.order', compact('order'));
    }

    public function reorder(Request $request, PrintOrder $order, ManualOrderService $manualOrders): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeHistory($user);
        abort_unless($user->hasRole(RoleSlug::ShopOwner) || $user->hasRole(RoleSlug::ShopAssistant), 403);

        $order = $this->scopeCompletedOrders(PrintOrder::query(), $user)->whereKey($order->id)->firstOrFail();
        $newOrder = $manualOrders->reorder($order, $user);

        return redirect()->route('orders.show', $newOrder)->with('success', 'New order created from completed work.');
    }

    /** Legacy customer archive URL kept available for existing links. */
    public function show(Request $request, Customer $customer): View
    {
        $user = $request->user();
        $this->authorizeHistory($user);
        abort_unless((int) $customer->tenant_id === (int) $user->company_id, 404);

        $orders = $this->scopeCompletedOrders(PrintOrder::query(), $user)
            ->where('customer_id', $customer->id)
            ->with([
                'branch',
                'assignedTo',
                'files',
                'statusHistories' => fn ($query) => $query->with('changedBy')->oldest(),
                'payments.recordedBy',
                'payments.histories' => fn ($query) => $query->with('changedBy')->oldest(),
            ])
            ->latest()
            ->get();

        abort_if($orders->isEmpty(), 404);

        return view('history.show', compact('customer', 'orders'));
    }

    private function authorizeHistory(User $user): void
    {
        $role = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));
        abort_unless(
            $user->company_id !== null
                && ! $this->entitlements->hasGrowth($user->company)
                && in_array($role, [RoleSlug::ShopOwner, RoleSlug::ShopAssistant], true),
            403
        );
    }

    private function scopeCompletedOrders(Builder $query, User $user): Builder
    {
        $query->where('status', PrintOrderStatus::Completed->value);

        $this->activeBranch->applyToOrders(
            $query,
            $user->company_id !== null ? $this->activeBranch->idFor($user) : null,
            (int) $user->company_id
        );

        return $query;
    }
}
