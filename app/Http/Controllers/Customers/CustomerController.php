<?php

namespace App\Http\Controllers\Customers;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerReminder;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Orders\ManualOrderService;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private readonly ActiveBranch $activeBranch) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $closedStatuses = [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value];
        $branchId = $user ? $this->activeBranch->idFor($user) : null;
        $query = Customer::query()
            ->withCount(['printOrders as open_orders_count' => fn (Builder $q) => $this->scopeVisibleOrders($q, $user)->whereNotIn('status', $closedStatuses)])
            ->withMax(['printOrders as last_order_at' => fn (Builder $q) => $this->scopeVisibleOrders($q, $user)], 'created_at')
            ->latest();

        if ($this->isRestrictedStaff($user) || $branchId !== null) {
            $query->whereHas('printOrders', fn (Builder $q) => $this->scopeVisibleOrders($q, $user));
        }

        if ($q = $request->string('q')->toString()) {
            $query->where(function ($builder) use ($q): void {
                $builder->where('name', 'ilike', "%{$q}%")
                    ->orWhere('phone', 'ilike', "%{$q}%")
                    ->orWhere('phone_normalized', 'ilike', "%{$q}%")
                    ->orWhere('email', 'ilike', "%{$q}%");
            });
        }

        $customers = $query->paginate(25)->withQueryString();

        $branchScopedRoles = [
            RoleSlug::BranchManager,
            RoleSlug::Designer,
            RoleSlug::Production,
            RoleSlug::Cashier,
        ];
        $balances = PrintOrder::query()
            ->whereIn('customer_id', $customers->pluck('id'))
            ->whereIn('branch_id', $this->activeBranch->validBranchIdsFor((int) $user->company_id))
            ->when(
                collect($branchScopedRoles)->contains(fn (RoleSlug $role) => $user->hasRole($role)),
                fn (Builder $q) => $q->where('branch_id', $user->branch_id)
            )
            ->when(
                $user->isShopOwner() && $branchId !== null,
                fn (Builder $q) => $q->where('branch_id', $branchId)
            )
            ->where('status', '!=', PrintOrderStatus::Cancelled->value)
            ->whereNotNull('quoted_amount')
            ->selectRaw('customer_id, SUM(CASE WHEN quoted_amount > amount_paid THEN quoted_amount - amount_paid ELSE 0 END) as balance_due')
            ->groupBy('customer_id')
            ->pluck('balance_due', 'customer_id');

        $customers->getCollection()->transform(function (Customer $customer) use ($balances): Customer {
            $customer->setAttribute('balance_due', (float) ($balances[$customer->id] ?? 0));

            return $customer;
        });

        return view('customers.index', [
            'customers' => $customers,
        ]);
    }

    public function show(Request $request, Customer $customer): View
    {
        $user = $request->user();
        $this->authorizeBranchCustomer($customer, $user);
        $visibleOrders = fn (): Builder => $this->scopeVisibleOrders($customer->printOrders()->getQuery(), $user);
        $openOrders = $visibleOrders()
            ->whereNotIn('status', [PrintOrderStatus::Completed->value, PrintOrderStatus::Cancelled->value])
            ->with('branch')
            ->latest()
            ->get();
        $completedOrders = $visibleOrders()
            ->where('status', PrintOrderStatus::Completed->value)
            ->with('statusHistories')
            ->latest()
            ->limit(5)
            ->get();
        $totalSpent = (float) $visibleOrders()
            ->where('status', '!=', PrintOrderStatus::Cancelled->value)
            ->sum('amount_paid');
        $balanceDue = (float) $visibleOrders()
            ->where('status', '!=', PrintOrderStatus::Cancelled->value)
            ->whereNotNull('quoted_amount')
            ->selectRaw('COALESCE(SUM(CASE WHEN quoted_amount > amount_paid THEN quoted_amount - amount_paid ELSE 0 END), 0) as balance_due')
            ->value('balance_due');

        $mergeCandidates = $user->isShopOwner()
            ? Customer::query()
                ->whereKeyNot($customer->id)
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'phone'])
            : collect();

        return view('customers.show', [
            'customer' => $customer,
            'openOrders' => $openOrders,
            'completedOrders' => $completedOrders,
            'totalSpent' => $totalSpent,
            'balanceDue' => $balanceDue,
            'reminders' => $customer->reminders()->whereNull('completed_at')
                ->when($user->hasRole(RoleSlug::BranchManager), fn (Builder $q) => $q->whereHas(
                    'printOrder', fn (Builder $orders) => $orders->where('branch_id', $user->branch_id)
                ))->latest()->get(),
            'mergeCandidates' => $mergeCandidates,
        ]);
    }

    public function orderAgain(Request $request, Customer $customer, ManualOrderService $manualOrders): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeBranchCustomer($customer, $user);
        abort_unless($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant) || $user->hasRole(RoleSlug::BranchManager), 403);
        $last = $customer->printOrders()
            ->when(($orderBranchId = $this->activeBranch->idFor($user)) !== null, fn (Builder $q) => $q->where('branch_id', $orderBranchId))
            ->latest()->first();
        $company = $user->company;

        $order = $manualOrders->create($company, $user, [
            'name' => $customer->name,
            'phone' => $customer->phone,
            'what_they_want' => $last?->instructions ?: 'Order again from previous job',
            'branch_id' => $last?->branch_id,
        ]);

        if ($last) {
            $order->forceFill([
                'job_type' => $last->job_type,
                'quantity' => $last->quantity,
                'specifications' => $last->specifications,
            ])->save();
        }

        return redirect()->route('orders.show', $order)->with('success', 'Draft order created from history.');
    }

    public function merge(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isShopOwner(), 403);
        $data = $request->validate([
            'keep_id' => ['required', 'integer', 'exists:customers,id'],
            'merge_id' => ['required', 'integer', 'different:keep_id', 'exists:customers,id'],
        ]);

        $tenantId = (int) $request->user()->company_id;

        DB::transaction(function () use ($data, $tenantId): void {
            $keep = Customer::query()->where('tenant_id', $tenantId)->findOrFail($data['keep_id']);
            $merge = Customer::query()->where('tenant_id', $tenantId)->findOrFail($data['merge_id']);

            PrintOrder::query()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $merge->id)
                ->update(['customer_id' => $keep->id]);

            CustomerReminder::query()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $merge->id)
                ->update(['customer_id' => $keep->id]);

            $merge->delete();
        });

        return redirect()
            ->route('customers.show', $data['keep_id'])
            ->with('success', 'Customers merged. Order history is kept on the remaining profile.');
    }

    private function scopeVisibleOrders(Builder $query, User $user): Builder
    {
        $query->whereIn('branch_id', $this->activeBranch->validBranchIdsFor((int) $user->company_id));

        if ($user->hasRole(RoleSlug::BranchManager)) {
            abort_if($user->branch_id === null, 403);

            return $query->where('branch_id', $user->branch_id);
        }

        if ($user->hasRole(RoleSlug::Designer) || $user->hasRole(RoleSlug::Production)) {
            return $query->where('assigned_to_user_id', $user->id);
        }

        if ($user->hasRole(RoleSlug::Cashier)) {
            abort_if($user->branch_id === null, 403);

            return $query->where('branch_id', $user->branch_id);
        }

        $branchId = $this->activeBranch->idFor($user);

        if ($branchId !== null) {
            return $query->where('branch_id', $branchId);
        }

        return $query;
    }

    private function authorizeBranchCustomer(Customer $customer, User $user): void
    {
        abort_unless((int) $customer->tenant_id === (int) $user->company_id, 404);
        if ($this->isRestrictedStaff($user)) {
            abort_unless(
                $customer->printOrders()->where(fn (Builder $q) => $this->scopeVisibleOrders($q, $user))->exists(),
                404
            );
        }

        $branchId = $this->activeBranch->idFor($user);
        if ($branchId !== null && ! $this->isRestrictedStaff($user)) {
            abort_unless(
                $customer->printOrders()->whereIn('branch_id', $this->activeBranch->validBranchIdsFor((int) $user->company_id))->where('branch_id', $branchId)->exists(),
                404
            );
        }
    }

    private function isRestrictedStaff(User $user): bool
    {
        return $user->hasRole(RoleSlug::BranchManager)
            || $user->hasRole(RoleSlug::Designer)
            || $user->hasRole(RoleSlug::Production)
            || $user->hasRole(RoleSlug::Cashier);
    }
}
