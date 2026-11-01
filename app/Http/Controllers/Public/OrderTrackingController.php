<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    public function show(string $shop, string $token): View
    {
        $company = Company::query()
            ->where('slug', $shop)
            ->firstOrFail();

        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->with(['customer', 'branch'])
            ->firstOrFail();

        return view('public.orders.track', [
            'shop' => $company,
            'order' => $order,
        ]);
    }
}
