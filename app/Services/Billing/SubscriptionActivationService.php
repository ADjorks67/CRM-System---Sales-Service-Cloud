<?php

namespace App\Services\Billing;

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Models\User;
use App\Notifications\SubscriptionActivatedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionActivationService
{
    /**
     * Activate a subscription from a verified Paystack transaction payload.
     *
     * @param  array<string, mixed>  $verified
     */
    public function activateFromVerifiedCheckout(SubscriptionCheckout $checkout, array $verified): Subscription
    {
        $status = strtolower((string) ($verified['status'] ?? ''));
        if ($status !== 'success') {
            throw ValidationException::withMessages([
                'payment' => 'Transaction is not successful.',
            ]);
        }

        $paidAmountKobo = (int) ($verified['amount'] ?? 0);
        $expectedKobo = (int) round(((float) $checkout->amount) * 100);
        $currency = strtoupper((string) ($verified['currency'] ?? ''));

        if ($paidAmountKobo !== $expectedKobo) {
            Log::warning('Paystack amount mismatch for subscription checkout', [
                'reference' => $checkout->reference,
                'expected' => $expectedKobo,
                'actual' => $paidAmountKobo,
            ]);

            throw ValidationException::withMessages([
                'payment' => 'Paid amount does not match the checkout amount.',
            ]);
        }

        if ($currency !== strtoupper((string) $checkout->currency)) {
            throw ValidationException::withMessages([
                'payment' => 'Paid currency does not match the checkout currency.',
            ]);
        }

        $metadata = is_array($verified['metadata'] ?? null) ? $verified['metadata'] : [];
        $metaTenant = (int) ($metadata['tenant_id'] ?? 0);
        $metaPlan = (int) ($metadata['plan_id'] ?? 0);

        if ($metaTenant > 0 && $metaTenant !== (int) $checkout->tenant_id) {
            throw ValidationException::withMessages([
                'payment' => 'Tenant mismatch for this payment.',
            ]);
        }

        if ($metaPlan > 0 && $metaPlan !== (int) $checkout->plan_id) {
            throw ValidationException::withMessages([
                'payment' => 'Plan mismatch for this payment.',
            ]);
        }

        return DB::transaction(function () use ($checkout, $verified): Subscription {
            /** @var SubscriptionCheckout $locked */
            $locked = SubscriptionCheckout::query()
                ->whereKey($checkout->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPaid()) {
                return Subscription::query()
                    ->where('tenant_id', $locked->tenant_id)
                    ->firstOrFail();
            }

            $locked->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
                'failure_reason' => null,
            ])->save();

            $periodDays = (int) config('relata.billing.period_days', 30);
            $startsAt = now();
            $endsAt = now()->addDays($periodDays);

            $subscription = Subscription::query()
                ->where('tenant_id', $locked->tenant_id)
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                $subscription = Subscription::query()->create([
                    'tenant_id' => $locked->tenant_id,
                    'plan_id' => $locked->plan_id,
                    'status' => SubscriptionStatus::Active->value,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'renews_at' => $endsAt,
                    'extra_branches' => 0,
                    'last_payment_reference' => $locked->reference,
                    'paystack_customer_code' => data_get($verified, 'customer.customer_code'),
                ]);
            } else {
                if ($subscription->last_payment_reference === $locked->reference
                    && $subscription->status === SubscriptionStatus::Active->value) {
                    return $subscription;
                }

                $subscription->forceFill([
                    'plan_id' => $locked->plan_id,
                    'status' => SubscriptionStatus::Active->value,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'renews_at' => $endsAt,
                    'cancelled_at' => null,
                    'last_payment_reference' => $locked->reference,
                    'paystack_customer_code' => data_get($verified, 'customer.customer_code')
                        ?: $subscription->paystack_customer_code,
                ])->save();
            }

            $subscription = $subscription->fresh(['plan']) ?? $subscription;

            if ($locked->confirmation_email_sent_at === null) {
                $locked->forceFill(['confirmation_email_sent_at' => now()])->save();
                $this->notifyOwner($locked, $subscription);
            }

            return $subscription;
        });
    }

    public function markCheckoutFailed(SubscriptionCheckout $checkout, string $reason): void
    {
        if ($checkout->isPaid()) {
            return;
        }

        $checkout->forceFill([
            'status' => 'failed',
            'failed_at' => now(),
            'failure_reason' => Str::limit($reason, 255, ''),
        ])->save();

        $subscription = Subscription::query()->where('tenant_id', $checkout->tenant_id)->first();
        if ($subscription && $subscription->status === SubscriptionStatus::Pending->value) {
            $subscription->forceFill([
                'status' => SubscriptionStatus::Failed->value,
            ])->save();
        }
    }

    public function markCheckoutAbandoned(SubscriptionCheckout $checkout): void
    {
        if ($checkout->isPaid() || in_array($checkout->status, ['failed', 'abandoned'], true)) {
            return;
        }

        $checkout->forceFill([
            'status' => 'abandoned',
            'abandoned_at' => now(),
        ])->save();
    }

    private function notifyOwner(SubscriptionCheckout $checkout, Subscription $subscription): void
    {
        $owner = User::query()
            ->where('company_id', $checkout->tenant_id)
            ->whereHas('role', fn ($q) => $q->where('slug', RoleSlug::ShopOwner->value))
            ->orderBy('id')
            ->first();

        if ($owner === null && $checkout->initiated_by_user_id) {
            $owner = User::query()->find($checkout->initiated_by_user_id);
        }

        $owner?->notify(new SubscriptionActivatedNotification($subscription, $checkout));
    }
}
