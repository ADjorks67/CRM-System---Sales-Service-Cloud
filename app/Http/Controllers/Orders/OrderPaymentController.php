<?php

namespace App\Http\Controllers\Orders;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentRecordingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RecordManualPaymentRequest;
use App\Models\OrderPayment;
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

    public function confirm(PrintOrder $order, OrderPayment $payment): RedirectResponse
    {
        $this->authorize('managePayments', $order);
        abort_unless((int) $payment->print_order_id === (int) $order->id, 404);

        $payment->forceFill([
            'recording_status' => PaymentRecordingStatus::Confirmed,
            'recorded_by_user_id' => $payment->recorded_by_user_id ?: request()->user()?->id,
        ])->save();

        $this->recalc($order);
        $this->paymentEmails->notifyOrderPaymentConfirmed($payment->fresh() ?? $payment);

        return back()->with('success', 'Payment confirmed.');
    }

    public function reject(PrintOrder $order, OrderPayment $payment): RedirectResponse
    {
        $this->authorize('managePayments', $order);
        abort_unless((int) $payment->print_order_id === (int) $order->id, 404);

        $payment->forceFill([
            'recording_status' => PaymentRecordingStatus::Rejected,
            'recorded_by_user_id' => $payment->recorded_by_user_id ?: request()->user()?->id,
        ])->save();

        $this->recalc($order);

        return back()->with('success', 'Payment rejected.');
    }

    private function recalc(PrintOrder $order): void
    {
        $paid = (float) $order->payments()
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->sum('amount');

        $quoted = (float) ($order->quoted_amount ?? 0);
        $status = 'unpaid';
        if ($paid > 0 && $quoted > 0 && $paid + 0.009 >= $quoted) {
            $status = 'paid';
        } elseif ($paid > 0) {
            $status = 'partial';
        }

        $order->forceFill([
            'amount_paid' => $paid,
            'payment_status' => $status,
        ])->save();
    }
}
