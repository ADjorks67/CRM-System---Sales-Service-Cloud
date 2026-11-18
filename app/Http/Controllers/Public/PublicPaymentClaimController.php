<?php

namespace App\Http\Controllers\Public;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicPaymentClaimController extends Controller
{
    public function store(Request $request, string $shop, string $token): RedirectResponse
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        /** @var PrintOrder $order */
        $order = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->firstOrFail();

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999.99'],
            'method' => ['required', 'in:mobile_money,cash,bank_transfer,other'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $balance = (float) $order->balanceDue();

        if ($order->quoted_amount !== null && $balance > 0 && $amount > $balance + 0.009) {
            return back()
                ->withInput()
                ->withErrors([
                    'amount' => 'Amount cannot exceed the outstanding balance of GH₵ '.number_format($balance, 2).'.',
                ]);
        }

        DB::transaction(function () use ($company, $order, $amount, $data): void {
            $payment = OrderPayment::withoutGlobalScopes()->create([
                'tenant_id' => $company->id,
                'print_order_id' => $order->id,
                'amount' => $amount,
                'currency' => $order->currency ?: 'GHS',
                'method' => PaymentMethod::from($data['method']),
                'paid_at' => now(),
                'reference' => $data['reference'] ?? null,
                'notes' => 'Customer claimed payment via tracking page',
                'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
                'gateway' => 'manual',
            ]);

            OrderPaymentHistory::withoutGlobalScopes()->create([
                'tenant_id' => $company->id,
                'order_payment_id' => $payment->id,
                'to_status' => PaymentRecordingStatus::AwaitingConfirmation->value,
            ]);
        });

        return back()->with('success', 'Thanks — the shop will confirm when the payment is seen.');
    }
}
