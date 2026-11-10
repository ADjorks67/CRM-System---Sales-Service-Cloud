<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\PrintOrder;
use Illuminate\Http\RedirectResponse;

class RevokeTrackingTokenController extends Controller
{
    public function __invoke(PrintOrder $order): RedirectResponse
    {
        $this->authorize('update', $order);

        $order->forceFill([
            'tracking_token' => null,
        ])->save();

        return redirect()
            ->to(route('orders.show', $order).'#files')
            ->with('success', 'Tracking link revoked. The old link no longer works.');
    }
}
