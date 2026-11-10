<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\PrintOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class RegenerateTrackingTokenController extends Controller
{
    public function __invoke(PrintOrder $order): RedirectResponse
    {
        $this->authorize('update', $order);

        $order->forceFill([
            'tracking_token' => Str::random(48),
        ])->save();

        return back()->with('success', 'Tracking link regenerated. The old link no longer works.');
    }
}
