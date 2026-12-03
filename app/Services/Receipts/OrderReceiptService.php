<?php

namespace App\Services\Receipts;

use App\Enums\PaymentRecordingStatus;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderReceipt;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Payments\OrderPaymentCalculator;
use Illuminate\Support\Collection;

/**
 * Issues and voids the single official receipt per order. Receipts are
 * created inside the same transaction that records or confirms the
 * final payment; receipt numbers are per-shop sequential and never
 * reused, even after a void.
 */
class OrderReceiptService
{
    public function __construct(
        private readonly OrderPaymentCalculator $calculator,
        private readonly UserSignatureStore $signatures,
    ) {}

    /**
     * Creates the order's receipt when the counted payments cover the
     * quoted total. Safe to call after every payment change: it is a
     * no-op while a receipt is already active or the order is not fully
     * paid. Must run inside the caller's transaction.
     */
    public function sync(PrintOrder $order, ?User $actor = null): ?OrderReceipt
    {
        if ($this->activeFor($order) !== null) {
            return null;
        }

        $order = $order->fresh() ?? $order;
        $quoted = (float) ($order->quoted_amount ?? 0);

        if ($quoted <= 0 || $this->calculator->paidTotal($order) + 0.009 < $quoted) {
            return null;
        }

        // Lock the shop row so two concurrent final payments cannot claim
        // the same receipt number.
        Company::query()->whereKey($order->tenant_id)->lockForUpdate()->firstOrFail();

        $previous = OrderReceipt::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->where('print_order_id', $order->id)
            ->where('status', 'void')
            ->latest('id')
            ->first();

        // Numbers follow creation order per shop; pad to four digits.
        $issuedCount = OrderReceipt::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->count() + 1;

        $receipt = OrderReceipt::withoutGlobalScopes()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'receipt_number' => 'RC-'.str_pad((string) $issuedCount, 4, '0', STR_PAD_LEFT),
            'status' => 'issued',
            'issued_at' => now(),
            'issued_by_user_id' => $actor?->id,
            'supersedes_receipt_id' => $previous?->id,
        ]);

        $this->snapshotSignature($receipt, $order, $actor);

        return $receipt;
    }

    /**
     * Snapshots the signer's signature onto the receipt at issue. The
     * signer is whoever recorded or confirmed the final payment; when
     * no actor is known (e.g. backfill) the recorder of the last
     * counted payment is used. Receipts issued without a signature
     * still record who signed so the printed name can be shown.
     */
    private function snapshotSignature(OrderReceipt $receipt, PrintOrder $order, ?User $actor): void
    {
        $signer = $actor;
        if ($signer === null) {
            $signer = $this->countedPayments($order)->last()?->recordedBy;
        }
        if ($signer === null) {
            return;
        }

        $this->signatures->snapshotFor($receipt, $signer);
    }

    /**
     * Voids the order's active receipt after a reversal. No-op when the
     * order still has no active receipt or remains fully paid through
     * other counted payments.
     */
    public function voidIfUnpaid(PrintOrder $order, string $reason, User $actor): ?OrderReceipt
    {
        $receipt = $this->activeFor($order);

        if ($receipt === null) {
            return null;
        }

        $order = $order->fresh() ?? $order;
        $quoted = (float) ($order->quoted_amount ?? 0);

        if ($quoted > 0 && $this->calculator->paidTotal($order) + 0.009 >= $quoted) {
            return null;
        }

        $receipt->forceFill([
            'status' => 'void',
            'voided_at' => now(),
            'voided_by_user_id' => $actor->id,
            'void_reason' => mb_substr($reason, 0, 500),
        ])->save();

        return $receipt;
    }

    public function activeFor(PrintOrder $order): ?OrderReceipt
    {
        return OrderReceipt::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->where('print_order_id', $order->id)
            ->where('status', 'issued')
            ->latest('id')
            ->first();
    }

    public function latestFor(PrintOrder $order): ?OrderReceipt
    {
        return OrderReceipt::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->where('print_order_id', $order->id)
            ->latest('id')
            ->first();
    }

    /**
     * Counted payments for the receipt timeline: real payment entries
     * that currently count toward the paid total.
     *
     * @return Collection<int, OrderPayment>
     */
    public function countedPayments(PrintOrder $order)
    {
        return OrderPayment::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->where('print_order_id', $order->id)
            ->where('entry_type', 'payment')
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->with('recordedBy')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();
    }
}
