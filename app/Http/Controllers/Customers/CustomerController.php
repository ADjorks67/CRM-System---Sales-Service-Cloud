<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PrintOrder;
use App\Services\Orders\ManualOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $query = Customer::query()
            ->withCount('printOrders')
            ->withMax('printOrders as last_order_at', 'created_at')
            ->withSum('printOrders as total_spent', 'amount_paid')
            ->latest();

        if ($q = $request->string('q')->toString()) {
            $query->where(function ($builder) use ($q): void {
                $builder->where('name', 'ilike', "%{$q}%")
                    ->orWhere('phone', 'ilike', "%{$q}%")
                    ->orWhere('phone_normalized', 'ilike', "%{$q}%");
            });
        }

        $customers = $query->paginate(25)->withQueryString();

        $balances = PrintOrder::query()
            ->whereIn('customer_id', $customers->pluck('id'))
            ->whereNotNull('quoted_amount')
            ->get(['customer_id', 'quoted_amount', 'amount_paid'])
            ->groupBy('customer_id')
            ->map(fn ($rows) => $rows->sum(fn ($row) => max(0, (float) $row->quoted_amount - (float) $row->amount_paid)));

        $customers->getCollection()->transform(function (Customer $customer) use ($balances) {
            $customer->setAttribute('balance_due', (float) ($balances[$customer->id] ?? 0));

            return $customer;
        });

        return view('customers.index', [
            'customers' => $customers,
        ]);
    }

    public function show(Customer $customer): View
    {
        $customer->load(['printOrders' => fn ($q) => $q->latest()->limit(50)]);

        return view('customers.show', [
            'customer' => $customer,
            'reminders' => $customer->reminders()->whereNull('completed_at')->latest()->get(),
        ]);
    }

    public function orderAgain(Customer $customer, ManualOrderService $manualOrders): RedirectResponse
    {
        $last = $customer->printOrders()->latest()->first();
        $company = auth()->user()->company;

        $order = $manualOrders->create($company, auth()->user(), [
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
        $data = $request->validate([
            'keep_id' => ['required', 'integer', 'exists:customers,id'],
            'merge_id' => ['required', 'integer', 'different:keep_id', 'exists:customers,id'],
        ]);

        DB::transaction(function () use ($data): void {
            $keep = Customer::query()->findOrFail($data['keep_id']);
            $merge = Customer::query()->findOrFail($data['merge_id']);

            PrintOrder::query()->where('customer_id', $merge->id)->update(['customer_id' => $keep->id]);
            $merge->delete();
        });

        return back()->with('success', 'Customers merged.');
    }
}
