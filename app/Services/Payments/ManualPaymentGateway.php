<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starter plan gateway: records cash / Mobile Money / bank payments made to the shop.
 * Growth: replace or decorate with PaystackGateway — do not invent live provider calls here.
 */
class ManualPaymentGateway implements PaymentGateway
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function recordPayment(PrintOrder $order, array $payload, ?User $recordedBy = null): OrderPayment
    {
        $tenantId = $this->tenants->check();

        if ((int) $order->tenant_id !== $tenantId) {
            throw ValidationException::withMessages([
                'print_order_id' => 'Order does not belong to the active shop.',
            ]);
        }

        $method = PaymentMethod::tryFrom((string) ($payload['method'] ?? ''));
        if ($method === null) {
            throw ValidationException::withMessages([
                'method' => 'Choose a supported payment method.',
            ]);
        }

        $amount = round((float) ($payload['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Amount must be greater than zero.',
            ]);
        }

        $currency = strtoupper((string) ($payload['currency'] ?? $order->currency ?? 'GHS'));
        $paidAt = isset($payload['paid_at'])
            ? Carbon::parse($payload['paid_at'])
            : now();

        return DB::transaction(function () use ($tenantId, $order, $amount, $currency, $method, $paidAt, $recordedBy, $payload): OrderPayment {
            $payment = OrderPayment::query()->create([
                'tenant_id' => $tenantId,
                'print_order_id' => $order->id,
                'amount' => $amount,
                'currency' => $currency,
                'method' => $method,
                'paid_at' => $paidAt,
                'recorded_by_user_id' => $recordedBy?->id,
                'reference' => $payload['reference'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'recording_status' => PaymentRecordingStatus::Recorded,
                'gateway' => 'manual',
            ]);

            OrderPaymentHistory::query()->create([
                'tenant_id' => $tenantId,
                'order_payment_id' => $payment->id,
                'to_status' => PaymentRecordingStatus::Recorded->value,
                'changed_by_user_id' => $recordedBy?->id,
            ]);

            $confirmedTotal = (float) $order->payments()
                ->whereIn('recording_status', [
                    PaymentRecordingStatus::Recorded->value,
                    PaymentRecordingStatus::Confirmed->value,
                ])
                ->sum('amount');

            $order->forceFill([
                'amount_paid' => $confirmedTotal,
                'payment_status' => $this->derivePaymentStatus($order, $confirmedTotal),
            ])->save();

            return $payment;
        });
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
