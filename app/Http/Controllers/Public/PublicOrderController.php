<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicOrderRequest;
use App\Models\Company;
use App\Services\Orders\PublicOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicOrderController extends Controller
{
    public function create(string $shop): View
    {
        $company = $this->resolveShop($shop);

        abort_if($company->orders_paused, 403, 'This shop is not accepting online orders right now.');

        return view('public.orders.create', [
            'shop' => $company,
            'branch' => $company->primaryBranch(),
        ]);
    }

    public function store(StorePublicOrderRequest $request, string $shop, PublicOrderService $orders): RedirectResponse
    {
        $company = $this->resolveShop($shop);

        abort_if($company->orders_paused, 403, 'This shop is not accepting online orders right now.');

        $order = $orders->submit(
            $company,
            [
                ...$request->safe()->except(['files', 'consent', 'website']),
                'consent_text' => 'I agree that this shop may process my order details and files to fulfil my print job.',
            ],
            $request->file('files', []) ?? [],
        );

        return redirect()
            ->route('public.orders.confirmation', [
                'shop' => $company->slug,
                'token' => $order->tracking_token,
            ]);
    }

    public function confirmation(string $shop, string $token): View
    {
        $company = $this->resolveShop($shop);

        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tracking_token', $token)
            ->where('tenant_id', $company->id)
            ->with('customer')
            ->firstOrFail();

        return view('public.orders.confirmation', [
            'shop' => $company,
            'order' => $order,
            'trackingUrl' => route('public.orders.track', [
                'shop' => $company->slug,
                'token' => $order->tracking_token,
            ]),
        ]);
    }

    private function resolveShop(string $shop): Company
    {
        return Company::query()
            ->where('slug', $shop)
            ->where('setup_completed', true)
            ->firstOrFail();
    }
}
