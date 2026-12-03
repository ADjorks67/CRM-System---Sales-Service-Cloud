<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\Company;
use App\Models\JobType;
use App\Models\OrderFile;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Messaging\WhatsAppLinkBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCustomerViewService
{
    public function __construct(
        private readonly DepositGateService $deposits,
        private readonly WhatsAppLinkBuilder $whatsApp,
    ) {}

    public function isCurrent(PrintOrder $order): bool
    {
        return $order->customer_view_fingerprint !== null
            && hash_equals($order->customer_view_fingerprint, $this->fingerprint($order));
    }

    public function approve(PrintOrder $order, User $actor): PrintOrder
    {
        return DB::transaction(function () use ($order, $actor): PrintOrder {
            $locked = $this->lock($order);
            $this->assertReviewable($locked);

            $fingerprint = $this->fingerprint($locked);

            if ($locked->customer_view_fingerprint === $fingerprint && $locked->customer_view_reviewed_at !== null) {
                return $locked->refresh();
            }

            $locked->forceFill([
                'customer_view_reviewed_at' => now(),
                'customer_view_reviewed_by_user_id' => $actor->id,
                'customer_view_fingerprint' => $fingerprint,
            ])->save();

            OrderStatusHistory::query()->create([
                'tenant_id' => $locked->tenant_id,
                'print_order_id' => $locked->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'changed_by_user_id' => $actor->id,
                'note' => 'Customer view approved',
            ]);

            return $locked->refresh();
        });
    }

    public function send(PrintOrder $order, User $actor, string $shopPhone): string
    {
        return DB::transaction(function () use ($order, $actor, $shopPhone): string {
            $locked = $this->lock($order);
            $this->assertSendable($locked);

            if (! $this->isCurrent($locked)) {
                throw ValidationException::withMessages([
                    'customer_view' => 'Review and approve the customer view before sending.',
                ]);
            }

            OrderStatusHistory::query()->create([
                'tenant_id' => $locked->tenant_id,
                'print_order_id' => $locked->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'changed_by_user_id' => $actor->id,
                'note' => 'Customer tracking link opened in WhatsApp',
            ]);

            $locked->loadMissing(['customer', 'tenant']);

            return $this->whatsApp->forOrder($locked, $shopPhone);
        });
    }

    public function fingerprint(PrintOrder $order): string
    {
        $order->loadMissing(['customer', 'tenant']);

        $jobType = $order->jobTypeDefinition();
        $usesPickup = $jobType?->uses_pickup ?? true;
        $usesQuantity = $jobType?->uses_quantity ?? true;
        $shop = $order->tenant;

        $payload = [
            'reference' => $order->reference,
            'tracking_token' => $order->tracking_token,
            'status' => $this->statusValue($order),
            'customer' => [
                'name' => $order->customer?->name,
            ],
            'job_type' => $this->jobTypePayload($jobType),
            'quantity' => $usesQuantity ? (int) $order->quantity : null,
            'specifications' => $this->canonicalize($order->specifications ?? []),
            'fulfillment_preference' => $usesPickup ? $order->fulfillment_preference : null,
            'requested_deadline_at' => $usesPickup && $order->requested_deadline_at !== null
                ? $order->requested_deadline_at->toIso8601String()
                : null,
            'confirmed_deadline_at' => $usesPickup && $order->confirmed_deadline_at !== null
                ? $order->confirmed_deadline_at->toIso8601String()
                : null,
            'quoted_amount' => $order->quoted_amount === null ? null : (string) $order->quoted_amount,
            'amount_paid' => (string) $order->amount_paid,
            'payment_status' => $order->payment_status,
            'customer_note' => $order->customer_note,
            'deposit_required' => $shop ? $this->deposits->depositRequiredAmount($order, $shop) : null,
            'shop' => $this->shopPayload($shop),
            'files' => $this->visibleFilePayload($order),
            'proofs' => $this->proofPayload($order),
        ];

        return hash('sha256', json_encode(
            $this->canonicalize($payload),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
    }

    private function lock(PrintOrder $order): PrintOrder
    {
        return PrintOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private function assertReviewable(PrintOrder $order): void
    {
        if ($this->isClosed($order)) {
            throw ValidationException::withMessages([
                'customer_view' => 'Closed orders cannot be sent to the customer.',
            ]);
        }

        if (blank($order->tracking_token)) {
            throw ValidationException::withMessages([
                'tracking_token' => 'Regenerate the tracking link before approving the customer view.',
            ]);
        }
    }

    private function assertSendable(PrintOrder $order): void
    {
        $this->assertReviewable($order);

        $phone = preg_replace('/\D+/', '', (string) ($order->customer?->phone_normalized ?: $order->customer?->phone)) ?: '';
        if ($phone === '') {
            throw ValidationException::withMessages([
                'customer_view' => 'Add a customer phone number before sending on WhatsApp.',
            ]);
        }
    }

    private function isClosed(PrintOrder $order): bool
    {
        $status = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::tryFrom((string) $order->status);

        return in_array($status, [PrintOrderStatus::Completed, PrintOrderStatus::Cancelled], true);
    }

    private function statusValue(PrintOrder $order): ?string
    {
        $status = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::tryFrom((string) $order->status);

        return $status?->value;
    }

    private function jobTypePayload(?JobType $jobType): ?array
    {
        if ($jobType === null) {
            return null;
        }

        return [
            'key' => $jobType->key,
            'name' => $jobType->name,
            'uses_pickup' => $jobType->uses_pickup,
            'uses_quantity' => $jobType->uses_quantity,
            'delivery_label' => $jobType->delivery_label,
            'status_labels' => $this->canonicalize($jobType->status_labels ?? []),
            'fields' => $this->canonicalize($jobType->fields ?? []),
        ];
    }

    private function shopPayload(?Company $shop): ?array
    {
        if ($shop === null) {
            return null;
        }

        $settings = $shop->settings ?? [];
        $paymentMethods = $settings['payment_methods'] ?? ['cash' => true, 'mobile_money' => true];

        return [
            'name' => $shop->name,
            'slug' => $shop->slug,
            'payment' => [
                'methods' => $this->canonicalize($paymentMethods),
                'momo_number' => $settings['momo_number'] ?? null,
                'momo_network' => $settings['momo_network'] ?? null,
                'momo_account_name' => $settings['momo_account_name'] ?? null,
                'bank_details' => $settings['bank_details'] ?? null,
                'paystack_payment_link' => $settings['paystack_payment_link'] ?? null,
                'paystack_payment_label' => $settings['paystack_payment_label'] ?? null,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function visibleFilePayload(PrintOrder $order): array
    {
        return OrderFile::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->where('print_order_id', $order->id)
            ->whereNull('order_proof_id')
            ->whereIn('visibility', ['customer_upload', 'shared_with_customer'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'original_name', 'mime_type', 'visibility', 'customer_label', 'source'])
            ->map(fn (OrderFile $file): array => [
                'id' => $file->id,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'visibility' => $file->visibility,
                'customer_label' => $file->customer_label,
                'source' => $file->source,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function proofPayload(PrintOrder $order): array
    {
        $proofs = OrderProof::withoutGlobalScopes()
            ->where('tenant_id', $order->tenant_id)
            ->where('print_order_id', $order->id)
            ->orderBy('version')
            ->orderBy('id')
            ->get();

        $latestProof = $proofs->sortByDesc('version')->first();

        return $proofs->map(function (OrderProof $proof) use ($latestProof): array {
            $isLatest = $latestProof !== null && $proof->is($latestProof);

            return [
                'id' => $proof->id,
                'version' => $proof->version,
                'status' => $proof->status,
                'note' => $isLatest ? $proof->note : null,
                'preview_url' => $isLatest ? $proof->preview_url : null,
                'original_name' => $isLatest ? $proof->original_name : null,
                'path' => $isLatest ? $proof->path : null,
                'customer_comment' => $isLatest ? $proof->customer_comment : null,
                'responded_at' => $isLatest && $proof->responded_at !== null
                    ? $proof->responded_at->toIso8601String()
                    : null,
                'files' => $isLatest ? $this->proofFilePayload($proof) : [],
            ];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function proofFilePayload(OrderProof $proof): array
    {
        return OrderFile::withoutGlobalScopes()
            ->where('tenant_id', $proof->tenant_id)
            ->where('order_proof_id', $proof->id)
            ->orderBy('id')
            ->get(['id', 'original_name', 'mime_type', 'visibility', 'customer_label', 'source'])
            ->map(fn (OrderFile $file): array => [
                'id' => $file->id,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'visibility' => $file->visibility,
                'customer_label' => $file->customer_label,
                'source' => $file->source,
            ])
            ->all();
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }
}
