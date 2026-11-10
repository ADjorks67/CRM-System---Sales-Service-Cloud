<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DepositOverrideController extends Controller
{
    public function __invoke(Request $request, PrintOrder $order, EntitlementService $entitlements): RedirectResponse
    {
        $entitlements->assertGrowth($request->user()->company);
        $this->authorize('confirmPrice', $order);

        $data = $request->validate([
            'deposit_override_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $percent = $data['deposit_override_percent'] ?? null;
        $order->forceFill([
            'deposit_override_percent' => $percent === null || $percent === '' ? null : (float) $percent,
        ])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => $request->user()->id,
            'note' => $percent === null || $percent === ''
                ? 'Deposit override cleared (use shop job-type rules)'
                : 'Deposit override set to '.$percent.'%',
        ]);

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Deposit override updated.');
    }
}
