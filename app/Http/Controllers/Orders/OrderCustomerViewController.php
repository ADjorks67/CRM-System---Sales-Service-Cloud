<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\PrintOrder;
use App\Services\Orders\OrderCustomerViewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderCustomerViewController extends Controller
{
    public function approve(Request $request, PrintOrder $order, OrderCustomerViewService $customerViews): RedirectResponse
    {
        $this->authorize('reviewCustomerView', $order);

        try {
            $customerViews->approve($order, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->to(route('orders.show', $order).'#review')
                ->withErrors($exception->errors());
        }

        return redirect()
            ->to(route('orders.show', $order).'#review')
            ->with('success', 'Customer view approved.');
    }

    public function send(Request $request, PrintOrder $order, OrderCustomerViewService $customerViews): RedirectResponse
    {
        $this->authorize('sendCustomerView', $order);

        $company = $request->user()?->company;
        $settings = $company?->settings ?? [];
        $shopPhone = $company?->phone ?: ($settings['momo_number'] ?? null);

        try {
            $url = $customerViews->send($order, $request->user(), (string) ($shopPhone ?? ''));
        } catch (ValidationException $exception) {
            return redirect()
                ->to(route('orders.show', $order).'#review')
                ->withErrors($exception->errors());
        }

        return redirect()->away($url);
    }
}
