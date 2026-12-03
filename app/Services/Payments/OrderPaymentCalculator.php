<?php

namespace App\Services\Payments;

use App\Enums\PaymentRecordingStatus;
use App\Models\PrintOrder;

/**
 * Recomputes an order's paid total and payment status from counted
 * payment rows only. Reversed, rejected and pending-claim rows never
 * contribute, so totals stay correct after reversals.
 */
class OrderPaymentCalculator
{
    public function recalculate(PrintOrder $order): void
    {
        $paid = (float) $order->payments()
            ->where('entry_type', 'payment')
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->sum('amount');

        $order->forceFill([
            'amount_paid' => $paid,
            'payment_status' => $this->derivePaymentStatus($order, $paid),
        ])->save();
    }

    public function paidTotal(PrintOrder $order): float
    {
        return (float) $order->payments()
            ->where('entry_type', 'payment')
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->sum('amount');
    }

    private function derivePaymentStatus(PrintOrder $order, float $paid): string
    {
        $quoted = (float) ($order->quoted_amount ?? 0);

        if ($paid <= 0) {
            return 'unpaid';
        }

        if ($quoted > 0 && $paid + 0.009 >= $quoted) {
            return 'paid';
        }

        return 'partial';
    }
}
