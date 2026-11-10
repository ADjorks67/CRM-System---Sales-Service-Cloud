<?php

namespace App\Services\Billing;

use App\Models\PaystackWebhookEvent;
use App\Models\SubscriptionAddOnCharge;
use App\Models\SubscriptionCheckout;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PaystackWebhookProcessor
{
    public function __construct(
        private readonly PaystackClient $paystack,
        private readonly SubscriptionActivationService $activation,
        private readonly AddOnActivationService $addOnActivation,
    ) {}

    /**
     * @return array{status: string, reason?: string}
     */
    public function handle(string $rawBody, string $signature): array
    {
        if (! $this->paystack->isConfigured()) {
            Log::info('Paystack webhook received but PAYSTACK_SECRET_KEY is not configured.');

            return ['status' => 'ignored', 'reason' => 'not_configured'];
        }

        if (! $this->paystack->verifySignature($rawBody, $signature)) {
            return ['status' => 'invalid_signature'];
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($rawBody, true) ?: [];
        $eventType = (string) ($payload['event'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $reference = (string) ($data['reference'] ?? '');
        $eventKey = $this->eventKey($eventType, $data, $rawBody);

        if (PaystackWebhookEvent::query()->where('event_key', $eventKey)->exists()) {
            return ['status' => 'ok', 'reason' => 'already_processed'];
        }

        if ($eventType !== 'charge.success') {
            PaystackWebhookEvent::query()->create([
                'event_key' => $eventKey,
                'event_type' => $eventType !== '' ? $eventType : 'unknown',
                'reference' => $reference !== '' ? $reference : null,
                'processing_status' => 'ignored',
                'payload_summary' => $this->summary($data),
                'processed_at' => now(),
            ]);

            return ['status' => 'ok', 'reason' => 'event_ignored'];
        }

        if ($reference === '') {
            return ['status' => 'ok', 'reason' => 'missing_reference'];
        }

        $checkout = SubscriptionCheckout::query()->where('reference', $reference)->first();
        $addOnCharge = $checkout === null
            ? SubscriptionAddOnCharge::query()->where('reference', $reference)->first()
            : null;

        if ($checkout === null && $addOnCharge === null) {
            // Not a Relata SaaS checkout or add-on — leave order-payment provider rows alone here.
            PaystackWebhookEvent::query()->create([
                'event_key' => $eventKey,
                'event_type' => $eventType,
                'reference' => $reference,
                'processing_status' => 'ignored',
                'payload_summary' => array_merge($this->summary($data), ['note' => 'no_subscription_checkout']),
                'processed_at' => now(),
            ]);

            return ['status' => 'ok', 'reason' => 'not_subscription_checkout'];
        }

        if ($addOnCharge !== null) {
            try {
                $verified = $this->paystack->verifyTransaction($reference);
                $this->addOnActivation->activateFromVerifiedCharge($addOnCharge, $verified);

                PaystackWebhookEvent::query()->create([
                    'event_key' => $eventKey,
                    'event_type' => $eventType,
                    'reference' => $reference,
                    'processing_status' => 'processed',
                    'tenant_id' => $addOnCharge->tenant_id,
                    'payload_summary' => array_merge($this->summary($verified), [
                        'add_on_charge_id' => $addOnCharge->id,
                        'add_on_type' => $addOnCharge->type,
                    ]),
                    'processed_at' => now(),
                ]);

                return ['status' => 'ok', 'reason' => 'add_on_processed'];
            } catch (ValidationException $e) {
                $this->addOnActivation->markChargeFailed(
                    $addOnCharge,
                    collect($e->errors())->flatten()->first() ?: 'validation_failed'
                );

                PaystackWebhookEvent::query()->create([
                    'event_key' => $eventKey,
                    'event_type' => $eventType,
                    'reference' => $reference,
                    'processing_status' => 'rejected',
                    'tenant_id' => $addOnCharge->tenant_id,
                    'payload_summary' => [
                        'errors' => $e->errors(),
                        'summary' => $this->summary($data),
                    ],
                    'processed_at' => now(),
                ]);

                return ['status' => 'ok', 'reason' => 'add_on_rejected'];
            }
        }

        try {
            $verified = $this->paystack->verifyTransaction($reference);
            $subscription = $this->activation->activateFromVerifiedCheckout($checkout, $verified);

            PaystackWebhookEvent::query()->create([
                'event_key' => $eventKey,
                'event_type' => $eventType,
                'reference' => $reference,
                'processing_status' => 'processed',
                'subscription_checkout_id' => $checkout->id,
                'tenant_id' => $checkout->tenant_id,
                'payload_summary' => array_merge($this->summary($verified), [
                    'subscription_id' => $subscription->id,
                    'plan_id' => $subscription->plan_id,
                ]),
                'processed_at' => now(),
            ]);

            return ['status' => 'ok'];
        } catch (ValidationException $e) {
            $this->activation->markCheckoutFailed($checkout, collect($e->errors())->flatten()->first() ?: 'validation_failed');

            PaystackWebhookEvent::query()->create([
                'event_key' => $eventKey,
                'event_type' => $eventType,
                'reference' => $reference,
                'processing_status' => 'rejected',
                'subscription_checkout_id' => $checkout->id,
                'tenant_id' => $checkout->tenant_id,
                'payload_summary' => [
                    'errors' => $e->errors(),
                    'summary' => $this->summary($data),
                ],
                'processed_at' => now(),
            ]);

            return ['status' => 'ok', 'reason' => 'rejected'];
        } catch (\Throwable $e) {
            Log::error('Paystack subscription webhook processing failed', [
                'reference' => $reference,
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function eventKey(string $eventType, array $data, string $rawBody): string
    {
        $id = (string) ($data['id'] ?? '');
        $reference = (string) ($data['reference'] ?? '');

        if ($id !== '') {
            return $eventType.':id:'.$id;
        }

        if ($reference !== '') {
            return $eventType.':ref:'.$reference;
        }

        return $eventType.':hash:'.hash('sha256', $rawBody);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function summary(array $data): array
    {
        return [
            'reference' => $data['reference'] ?? null,
            'amount' => $data['amount'] ?? null,
            'currency' => $data['currency'] ?? null,
            'status' => $data['status'] ?? null,
            'paid_at' => $data['paid_at'] ?? null,
            'channel' => $data['channel'] ?? null,
            'metadata' => [
                'tenant_id' => data_get($data, 'metadata.tenant_id'),
                'plan_id' => data_get($data, 'metadata.plan_id'),
                'plan_code' => data_get($data, 'metadata.plan_code'),
                'purpose' => data_get($data, 'metadata.purpose'),
            ],
        ];
    }
}
