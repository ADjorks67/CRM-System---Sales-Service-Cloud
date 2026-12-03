<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Receipts\OrderReceiptService;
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
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly OrderPaymentCalculator $calculator,
        private readonly OrderReceiptService $receipts,
        private readonly EntitlementService $entitlements,
    ) {}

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

        $company = $order->tenant;
        if ($company !== null
            && ! $this->entitlements->hasGrowth($company)
            && ! in_array($method, PaymentMethod::allowedForPlan(false), true)) {
            throw ValidationException::withMessages([
                'method' => 'This shop plan only accepts cash and Mobile Money payments.',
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

            $this->calculator->recalculate($order->fresh() ?? $order);
            $this->receipts->sync($order->fresh() ?? $order, $recordedBy);

            return $payment;
        });
    }
}
