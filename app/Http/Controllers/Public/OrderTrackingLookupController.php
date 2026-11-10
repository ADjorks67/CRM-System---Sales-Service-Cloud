<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PrintOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class OrderTrackingLookupController extends Controller
{
    public function create(string $shop): View
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        return view('public.orders.track-lookup', [
            'shop' => $company,
        ]);
    }

    public function store(Request $request, string $shop): RedirectResponse
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        $key = 'track-lookup:'.$company->id.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->withErrors([
                'reference' => 'Too many attempts. Please try again later.',
            ]);
        }
        RateLimiter::hit($key, 60);

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:40'],
            'phone_last4' => ['required', 'string', 'size:4', 'regex:/^\d{4}$/'],
        ]);

        $order = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('reference', $data['reference'])
            ->whereNotNull('tracking_token')
            ->first();

        $customer = $order
            ? Customer::withoutGlobalScopes()
                ->where('tenant_id', $company->id)
                ->whereKey($order->customer_id)
                ->first()
            : null;

        $phone = (string) ($customer?->phone_normalized ?: $customer?->phone);
        $last4 = $phone !== '' ? substr(preg_replace('/\D+/', '', $phone) ?: '', -4) : null;

        if ($order === null || $last4 === null || ! hash_equals($last4, $data['phone_last4'])) {
            return back()->withErrors([
                'reference' => 'We could not find that order. Check the order number and phone digits.',
            ])->onlyInput('reference');
        }

        return redirect()->route('public.orders.track', [
            'shop' => $company->slug,
            'token' => $order->tracking_token,
        ]);
    }
}
