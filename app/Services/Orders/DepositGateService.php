<?php

namespace App\Services\Orders;

use App\Models\Company;
use App\Models\PrintOrder;
use Illuminate\Validation\ValidationException;

class DepositGateService
{
    public function depositPercent(PrintOrder $order, Company $shop): float
    {
        if ($order->deposit_override_percent !== null) {
            return (float) $order->deposit_override_percent;
        }

        $settings = $shop->settings ?? [];
        $rules = $settings['deposit_rules'] ?? [];

        if (is_array($rules) && array_key_exists((string) $order->job_type, $rules)) {
            return (float) $rules[(string) $order->job_type];
        }

        return (float) ($settings['deposit_percent'] ?? 0);
    }

    public function depositRequiredAmount(PrintOrder $order, Company $shop): float
    {
        $quoted = (float) ($order->quoted_amount ?? 0);
        if ($quoted <= 0) {
            return 0.0;
        }

        $percent = $this->depositPercent($order, $shop);
        if ($percent <= 0) {
            return 0.0;
        }

        return round($quoted * ($percent / 100), 2);
    }

    public function assertCanEnterProduction(PrintOrder $order, Company $shop): void
    {
        $required = $this->depositRequiredAmount($order, $shop);
        if ($required > 0) {
            $paid = (float) $order->amount_paid;
            if ($paid + 0.009 < $required) {
                throw ValidationException::withMessages([
                    'status' => 'Collect a deposit of at least GH₵ '.number_format($required, 2).' before production.',
                ]);
            }
        }

        $settings = $shop->settings ?? [];
        $proofRequired = (bool) ($settings['require_proof_approval_before_production'] ?? false);
        $proofs = $order->proofs()->withoutGlobalScopes()->get();

        if (! $proofRequired && $proofs->isEmpty()) {
            return;
        }

        $hasApproved = $proofs->contains(
            fn ($proof): bool => in_array(strtolower((string) ($proof->status ?? '')), ['approved', 'accepted'], true)
        );

        if (! $hasApproved) {
            throw ValidationException::withMessages([
                'status' => 'A customer-approved proof is required before production.',
            ]);
        }
    }
}
