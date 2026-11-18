<?php

namespace App\Http\Controllers\History;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorizeHistory($user);

        $completedOrders = fn (Builder $query): Builder => $this->scopeCompletedOrders($query, $user);
        $customers = Customer::query()
            ->whereHas('printOrders', $completedOrders)
            ->withCount(['printOrders as completed_orders_count' => $completedOrders])
            ->orderBy('name')
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $search = $request->string('q')->toString();
                $query->where(function (Builder $customers) use ($search): void {
                    $customers->where('name', 'ilike', "%{$search}%")
                        ->orWhere('phone', 'ilike', "%{$search}%")
                        ->orWhere('phone_normalized', 'ilike', "%{$search}%");
                });
            })
            ->paginate(25)
            ->withQueryString();

        return view('history.index', compact('customers'));
    }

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

        if ($user->isShopOwner() && ($branchId = session('relata.active_branch_id'))) {
            $query->where('branch_id', (int) $branchId);
        }

        return $query;
    }
}
