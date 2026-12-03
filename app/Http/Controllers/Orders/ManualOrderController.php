<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreManualOrderRequest;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Services\Orders\ManualOrderService;
use App\Support\SubmissionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ManualOrderController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', PrintOrder::class);

        return view('orders.manual-create', [
            'branches' => auth()->user()->company?->branches()->orderBy('name')->get() ?? collect(),
        ]);
    }

    public function store(StoreManualOrderRequest $request, ManualOrderService $manualOrders): RedirectResponse
    {
        $this->authorize('create', PrintOrder::class);

        /** @var Company $company */
        $company = Company::query()->findOrFail(auth()->user()->company_id);

        $validated = $request->validated();
        $duplicateKey = 'manual-order:'.$request->user()->id.':'.md5((string) json_encode($validated));
        if (! app(SubmissionGuard::class)->claim($duplicateKey)) {
            return redirect()
                ->route('orders.index')
                ->with('error', 'This looks like a duplicate, it was already saved.');
        }

        $order = $manualOrders->create($company, $request->user(), $validated);

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Walk-in order '.$order->reference.' created.');
    }
}
