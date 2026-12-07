<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StartCheckoutRequest;
use App\Models\OrderFile;
use App\Models\SubscriptionCheckout;
use App\Services\Billing\PaystackClient;
use App\Services\Billing\SubscriptionActivationService;
use App\Services\Billing\SubscriptionCheckoutService;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(
        private readonly PlanCatalog $catalog,
        private readonly EntitlementService $entitlements,
        private readonly SubscriptionCheckoutService $checkouts,
        private readonly SubscriptionActivationService $activation,
        private readonly PaystackClient $paystack,
    ) {}

    public function index(Request $request): View
    {
        $company = $request->user()->company;
        abort_unless($company !== null, 403);

        $subscription = $this->entitlements->subscriptionFor($company);
        $subscription?->loadMissing('plan');
        $plans = $this->catalog->purchasablePlans();
        $latestCheckout = SubscriptionCheckout::query()
            ->where('tenant_id', $company->id)
            ->latest('id')
            ->first();

        $storagePlan = $subscription?->plan
            ?? $plans->firstWhere('code', 'starter')
            ?? $plans->first();
        $storageLimitBytes = $storagePlan !== null
            ? (int) $storagePlan->storage_limit_gb * 1024 * 1024 * 1024
            : 0;

        return view('billing.index', [
            'company' => $company,
            'subscription' => $subscription,
            'plans' => $plans,
            'latestCheckout' => $latestCheckout,
            'paystackConfigured' => $this->paystack->isConfigured(),
            'growthAvailable' => $this->catalog->growthAvailable(),
            'growthEnabled' => (bool) config('relata.growth_enabled', false),
            'growthInterestRecorded' => $company->growth_interest_at !== null,
            'storageUsage' => $storagePlan === null ? null : [
                'plan_id' => (int) $storagePlan->id,
                'used_bytes' => (int) OrderFile::withoutGlobalScopes()
                    ->where('tenant_id', $company->id)
                    ->sum('size_bytes'),
                'limit_bytes' => $storageLimitBytes,
                'limit_gb' => (int) $storagePlan->storage_limit_gb,
            ],
        ]);
    }

    public function growthInterest(Request $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_unless($company !== null, 403);

        if ($company->growth_interest_at === null) {
            $company->forceFill(['growth_interest_at' => now()])->save();
        }

        return redirect()
            ->route('billing.index')
            ->with('success', "Thanks — we'll let you know when Growth is ready.");
    }

    public function checkout(StartCheckoutRequest $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_unless($company !== null, 403);

        $plan = $this->catalog->findByCode($request->string('plan_code')->toString());
        abort_unless($plan !== null, 404);

        $result = $this->checkouts->startCheckout($company, $plan, $request->user());

        return redirect()->away($result['authorization_url']);
    }

    public function callback(Request $request): RedirectResponse
    {
        $company = $request->user()?->company;
        abort_unless($company !== null, 403);

        $reference = (string) $request->query('reference', $request->query('trxref', ''));

        if ($reference === '') {
            return redirect()
                ->route('billing.index')
                ->with('error', 'Payment reference missing. If you paid, wait for confirmation or retry.');
        }

        $checkout = SubscriptionCheckout::query()
            ->where('tenant_id', $company->id)
            ->where('reference', $reference)
            ->first();

        if ($checkout === null) {
            return redirect()
                ->route('billing.index')
                ->with('error', 'We could not find that checkout for your shop.');
        }

        if ($checkout->isPaid() || $this->entitlements->hasActiveSubscription($company)) {
            return redirect()
                ->route('billing.success')
                ->with('success', 'Subscription is active.');
        }

        // Browser redirect is never authoritative — show pending and optionally verify server-side.
        if ($this->paystack->isConfigured()) {
            try {
                $verified = $this->paystack->verifyTransaction($reference);
                if (strtolower((string) ($verified['status'] ?? '')) === 'success') {
                    $this->activation->activateFromVerifiedCheckout($checkout, $verified);

                    return redirect()
                        ->route('billing.success')
                        ->with('success', 'Payment verified. Your subscription is active.');
                }

                if (in_array(strtolower((string) ($verified['status'] ?? '')), ['failed', 'abandoned', 'reversed'], true)) {
                    $this->activation->markCheckoutFailed($checkout, 'Paystack status: '.$verified['status']);

                    return redirect()
                        ->route('billing.index')
                        ->with('error', 'Payment was not successful. You can retry checkout.');
                }
            } catch (\Throwable) {
                // Fall through to pending verification UI; webhook remains source of truth.
            }
        }

        return redirect()
            ->route('billing.pending', ['reference' => $reference])
            ->with('success', 'Payment received — confirming with Paystack. This page updates when verification completes.');
    }

    public function pending(Request $request): View
    {
        $company = $request->user()->company;
        abort_unless($company !== null, 403);

        $reference = (string) $request->query('reference', '');
        $checkout = $reference !== ''
            ? SubscriptionCheckout::query()->where('tenant_id', $company->id)->where('reference', $reference)->first()
            : SubscriptionCheckout::query()->where('tenant_id', $company->id)->latest('id')->first();

        return view('billing.pending', [
            'company' => $company,
            'checkout' => $checkout,
            'subscription' => $this->entitlements->subscriptionFor($company),
            'isActive' => $this->entitlements->hasActiveSubscription($company),
        ]);
    }

    public function success(Request $request): View|RedirectResponse
    {
        $company = $request->user()->company;
        abort_unless($company !== null, 403);

        if (! $this->entitlements->hasActiveSubscription($company)) {
            return redirect()
                ->route('billing.pending')
                ->with('error', 'Subscription is not active yet. Waiting for Paystack confirmation.');
        }

        return view('billing.success', [
            'company' => $company,
            'subscription' => $this->entitlements->subscriptionFor($company),
        ]);
    }
}
