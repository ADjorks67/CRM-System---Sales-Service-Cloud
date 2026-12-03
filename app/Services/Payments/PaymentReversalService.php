<?php

namespace App\Services\Payments;

use App\Enums\PaymentRecordingStatus;
use App\Events\OrderPaymentReversed;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Receipts\OrderReceiptService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a recorded or confirmed manual payment. The original row is
 * never edited or deleted: a linked reversal entry is created, both rows
 * get history entries, and the order totals are recalculated from the
 * remaining counted payments inside one locked transaction.
 */
class PaymentReversalService
{
    public function __construct(
        private readonly OrderPaymentCalculator $calculator,
        private readonly OrderReceiptService $receipts,
    ) {}

    public function reverse(OrderPayment $payment, string $reason, User $actor): OrderPayment
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages([
                'reason' => 'Give a reason for the reversal (at least 10 characters).',
            ]);
        }

        $reversal = DB::transaction(function () use ($payment, $reason, $actor): OrderPayment {
            /** @var OrderPayment $locked */
            $locked = OrderPayment::withoutGlobalScopes()
                ->whereKey($payment->id)
                ->where('tenant_id', $payment->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->entry_type !== 'payment') {
                throw ValidationException::withMessages([
                    'payment' => 'Only a payment can be reversed, not a reversal entry.',
                ]);
            }

            if ($locked->gateway !== 'manual') {
                throw ValidationException::withMessages([
                    'payment' => 'Only payments recorded in the shop can be reversed here.',
                ]);
            }

            if (! in_array($locked->recording_status, [
                PaymentRecordingStatus::Recorded,
                PaymentRecordingStatus::Confirmed,
            ], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Only recorded or confirmed payments can be reversed.',
                ]);
            }

            $alreadyReversed = OrderPayment::withoutGlobalScopes()
                ->where('reverses_payment_id', $locked->id)
                ->exists();

            if ($alreadyReversed) {
                throw ValidationException::withMessages([
                    'payment' => 'This payment has already been reversed.',
                ]);
            }

            $reversal = OrderPayment::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'print_order_id' => $locked->print_order_id,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'method' => $locked->method,
                'paid_at' => now(),
                'recorded_by_user_id' => $actor->id,
                'reference' => 'REV-'.$locked->id,
                'notes' => 'Reversal of payment #'.$locked->id.': '.$reason,
                'recording_status' => PaymentRecordingStatus::Reversed,
                'entry_type' => 'reversal',
                'reverses_payment_id' => $locked->id,
                'gateway' => 'manual',
            ]);

            OrderPaymentHistory::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'order_payment_id' => $reversal->id,
                'to_status' => PaymentRecordingStatus::Reversed->value,
                'changed_by_user_id' => $actor->id,
                'rejection_reason' => $reason,
            ]);

            $previousStatus = $locked->recording_status;
            $locked->forceFill(['recording_status' => PaymentRecordingStatus::Reversed])->save();

            OrderPaymentHistory::withoutGlobalScopes()->create([
                'tenant_id' => $locked->tenant_id,
                'order_payment_id' => $locked->id,
                'from_status' => $previousStatus->value,
                'to_status' => PaymentRecordingStatus::Reversed->value,
                'changed_by_user_id' => $actor->id,
                'rejection_reason' => $reason,
            ]);

            /** @var PrintOrder $order */
            $order = PrintOrder::withoutGlobalScopes()
                ->whereKey($locked->print_order_id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->calculator->recalculate($order);
            $this->receipts->voidIfUnpaid($order, $reason, $actor);

            return $reversal;
        });

        DB::afterCommit(fn () => event(new OrderPaymentReversed($payment->fresh(), $reversal, $actor)));

        return $reversal;
    }
}
