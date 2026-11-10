<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionCheckoutService
{
    public function __construct(
        private readonly PaystackClient $paystack,
        private readonly PlanCatalog $catalog,
    ) {}

    public function ensurePendingSubscription(Company $company, Plan $plan): Subscription
    {
        $existing = Subscription::query()->where('tenant_id', $company->id)->first();

        if ($existing) {
            if ($existing->status === SubscriptionStatus::Active->value && (int) $existing->plan_id === (int) $plan->id) {
                return $existing;
            }

            $existing->forceFill([
                'plan_id' => $plan->id,
                'status' => $existing->status === SubscriptionStatus::Active->value
                    ? SubscriptionStatus::Active->value
                    : SubscriptionStatus::Pending->value,
            ])->save();

            return $existing->fresh() ?? $existing;
        }

        return Subscription::query()->create([
            'tenant_id' => $company->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending->value,
            'extra_branches' => 0,
        ]);
    }

    /**
     * @return array{checkout: SubscriptionCheckout, authorization_url: string}
     */
    public function startCheckout(Company $company, Plan $plan, User $user): array
    {
        if (! $this->catalog->isCheckoutAvailable($plan)) {
            throw ValidationException::withMessages([
                'plan' => $plan->code === 'growth'
                    ? 'Growth is not available for purchase yet. Configure RELATA_GROWTH_PRICE_GHS first.'
                    : 'This plan is not available for checkout.',
            ]);
        }

        if (! $this->paystack->isConfigured()) {
            throw ValidationException::withMessages([
                'plan' => 'Paystack is not configured. Set PAYSTACK_SECRET_KEY (test mode) before checkout.',
            ]);
        }

        $this->ensurePendingSubscription($company, $plan);

        $amountMajor = (float) $plan->price_ghs;
        $amountKobo = (int) round($amountMajor * 100);
        if ($amountKobo <= 0) {
            throw ValidationException::withMessages([
                'plan' => 'Plan price is not configured.',
            ]);
        }

        $reference = 'relata_sub_'.$company->id.'_'.Str::lower(Str::random(16));

        return DB::transaction(function () use ($company, $plan, $user, $amountMajor, $amountKobo, $reference): array {
            $checkout = SubscriptionCheckout::query()->create([
                'tenant_id' => $company->id,
                'plan_id' => $plan->id,
                'initiated_by_user_id' => $user->id,
                'reference' => $reference,
                'status' => 'pending',
                'amount' => $amountMajor,
                'currency' => strtoupper((string) ($plan->currency ?: 'GHS')),
                'billing_interval' => (string) ($plan->billing_interval ?: 'monthly'),
                'metadata' => [
                    'tenant_id' => $company->id,
                    'plan_code' => $plan->code,
                    'plan_tier' => $plan->tier,
                ],
            ]);

            $initialized = $this->paystack->initializeTransaction([
                'email' => $user->email,
                'amount' => $amountKobo,
                'currency' => $checkout->currency,
                'reference' => $checkout->reference,
                'callback_url' => route('billing.callback'),
                'metadata' => [
                    'tenant_id' => $company->id,
                    'plan_id' => $plan->id,
                    'plan_code' => $plan->code,
                    'checkout_id' => $checkout->id,
                    'purpose' => 'relata_subscription',
                ],
            ]);

            $checkout->forceFill([
                'paystack_access_code' => $initialized['access_code'],
                'authorization_url' => $initialized['authorization_url'],
            ])->save();

            return [
                'checkout' => $checkout,
                'authorization_url' => $initialized['authorization_url'],
            ];
        });
    }
}
