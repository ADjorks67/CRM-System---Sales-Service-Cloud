<?php

namespace App\Http\Controllers\Orders;

use App\Contracts\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RecordManualPaymentRequest;
use App\Models\PrintOrder;
use App\Services\Notifications\PaymentConfirmationNotifier;
use Illuminate\Http\RedirectResponse;

class OrderPaymentController extends Controller
{
    public function __construct(private readonly PaymentConfirmationNotifier $paymentEmails) {}

    public function store(RecordManualPaymentRequest $request, PrintOrder $order, PaymentGateway $gateway): RedirectResponse
    {
        $this->authorize('managePayments', $order);

        $payment = $gateway->recordPayment($order, $request->validated(), $request->user());
        $this->paymentEmails->notifyOrderPaymentConfirmed($payment);

        return back()->with('success', 'Payment recorded.');
    }
}
