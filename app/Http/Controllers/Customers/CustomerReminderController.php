<?php

namespace App\Http\Controllers\Customers;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerReminder;
use App\Models\PrintOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomerReminderController extends Controller
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless(
            (int) $customer->tenant_id === (int) $request->user()?->company_id,
            403
        );
        $this->authorizeRestrictedCustomer($request, $customer);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:500'],
            'due_at' => ['nullable', 'date'],
            'print_order_id' => ['nullable', 'integer', 'exists:print_orders,id'],
            'type' => ['nullable', 'string', 'max:60'],
        ]);

        if (! empty($data['print_order_id'])) {
            $order = PrintOrder::query()
                ->where('tenant_id', $customer->tenant_id)
                ->where('customer_id', $customer->id)
                ->findOrFail($data['print_order_id']);
            $this->authorizeRestrictedOrder($request, $order);
        }

        CustomerReminder::query()->create([
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->id,
            'print_order_id' => $data['print_order_id'] ?? null,
            'type' => $data['type'] ?? 'follow_up',
            'message' => $data['message'],
            'due_at' => $data['due_at'] ?? now('Africa/Accra')->addDay(),
        ]);

        return back()->with('success', 'Reminder added.');
    }

    public function complete(Request $request, CustomerReminder $reminder): RedirectResponse
    {
        abort_unless(
            (int) $reminder->tenant_id === (int) $request->user()?->company_id,
            403
        );
        if ($request->user()->hasRole(RoleSlug::BranchManager)
            || $request->user()->hasRole(RoleSlug::Designer)
            || $request->user()->hasRole(RoleSlug::Production)
            || $request->user()->hasRole(RoleSlug::Cashier)) {
            $order = $reminder->printOrder;
            if ($order !== null) {
                $this->authorizeRestrictedOrder($request, $order);
            } else {
                $this->authorizeRestrictedCustomer($request, $reminder->customer);
            }
        }

        $reminder->forceFill(['completed_at' => now()])->save();

        return back()->with('success', 'Reminder marked done.');
    }

    private function authorizeRestrictedCustomer(Request $request, Customer $customer): void
    {
        $user = $request->user();
        if (! ($user->hasRole(RoleSlug::BranchManager)
            || $user->hasRole(RoleSlug::Designer)
            || $user->hasRole(RoleSlug::Production)
            || $user->hasRole(RoleSlug::Cashier))) {
            return;
        }

        $query = $customer->printOrders();
        if ($user->hasRole(RoleSlug::BranchManager) || $user->hasRole(RoleSlug::Cashier)) {
            abort_if($user->branch_id === null, 403);
            $query->where('branch_id', $user->branch_id);
        } else {
            $query->where('assigned_to_user_id', $user->id);
        }
        abort_unless($query->exists(), 404);
    }

    private function authorizeRestrictedOrder(Request $request, PrintOrder $order): void
    {
        $user = $request->user();
        if ($user->hasRole(RoleSlug::BranchManager) || $user->hasRole(RoleSlug::Cashier)) {
            abort_if($user->branch_id === null, 403);
            abort_unless((int) $order->branch_id === (int) $user->branch_id, 404);
        } elseif ($user->hasRole(RoleSlug::Designer) || $user->hasRole(RoleSlug::Production)) {
            abort_unless((int) $order->assigned_to_user_id === (int) $user->id, 404);
        }
    }
}
