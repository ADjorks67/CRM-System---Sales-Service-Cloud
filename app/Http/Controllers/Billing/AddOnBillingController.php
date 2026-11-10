<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionAddOnCharge;
use App\Services\Billing\AddOnActivationService;
use App\Services\Billing\PaystackClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AddOnBillingController extends Controller
{
    public function __construct(
        private readonly PaystackClient $paystack,
        private readonly AddOnActivationService $activation,
    ) {}

    public function callback(Request $request): RedirectResponse
    {
        $company = $request->user()?->company;
        abort_unless($company !== null, 403);

        $reference = (string) $request->query('reference', $request->query('trxref', ''));

        if ($reference === '') {
            return redirect()
                ->route('branches.index')
                ->with('error', 'Payment reference missing. If you paid, wait for webhook confirmation.');
        }

        $charge = SubscriptionAddOnCharge::query()
            ->where('tenant_id', $company->id)
            ->where('reference', $reference)
            ->first();

        if ($charge === null) {
            return redirect()
                ->route('billing.index')
                ->with('error', 'We could not find that add-on checkout for your shop.');
        }

        if ($charge->isPaid()) {
            return redirect()
                ->route('branches.index')
                ->with('success', 'Add-on payment already confirmed.');
        }

        if ($this->paystack->isConfigured()) {
            try {
                $verified = $this->paystack->verifyTransaction($reference);
                if (strtolower((string) ($verified['status'] ?? '')) === 'success') {
                    $this->activation->activateFromVerifiedCharge($charge, $verified);

                    return redirect()
                        ->route('branches.index')
                        ->with('success', 'Payment verified. Your add-on is active.');
                }

                if (in_array(strtolower((string) ($verified['status'] ?? '')), ['failed', 'abandoned', 'reversed'], true)) {
                    $this->activation->markChargeFailed($charge, 'Paystack status: '.$verified['status']);

                    return redirect()
                        ->route('branches.index')
                        ->with('error', 'Payment was not successful. The branch stays pending.');
                }
            } catch (\Throwable) {
                // Webhook remains source of truth.
            }
        }

        return redirect()
            ->route('billing.pending', ['reference' => $reference])
            ->with('success', 'Payment received — confirming with Paystack.');
    }
}
