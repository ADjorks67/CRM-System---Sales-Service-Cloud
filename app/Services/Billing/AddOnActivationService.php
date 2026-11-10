<?php

namespace App\Services\Billing;

use App\Models\Branch;
use App\Models\StaffBranchAssignment;
use App\Models\Subscription;
use App\Models\SubscriptionAddOnCharge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddOnActivationService
{
    /**
     * @param  array<string, mixed>  $verified
     */
    public function activateFromVerifiedCharge(SubscriptionAddOnCharge $charge, array $verified): SubscriptionAddOnCharge
    {
        $status = strtolower((string) ($verified['status'] ?? ''));
        if ($status !== 'success') {
            throw ValidationException::withMessages([
                'payment' => 'Transaction is not successful.',
            ]);
        }

        $paidAmountKobo = (int) ($verified['amount'] ?? 0);
        $expectedKobo = (int) round(((float) $charge->amount_ghs) * 100);
        $currency = strtoupper((string) ($verified['currency'] ?? ''));

        if ($paidAmountKobo !== $expectedKobo) {
            Log::warning('Paystack amount mismatch for add-on charge', [
                'reference' => $charge->reference,
                'expected' => $expectedKobo,
                'actual' => $paidAmountKobo,
            ]);

            throw ValidationException::withMessages([
                'payment' => 'Paid amount does not match the add-on amount.',
            ]);
        }

        if ($currency !== strtoupper((string) $charge->currency)) {
            throw ValidationException::withMessages([
                'payment' => 'Paid currency does not match the add-on currency.',
            ]);
        }

        return DB::transaction(function () use ($charge): SubscriptionAddOnCharge {
            /** @var SubscriptionAddOnCharge $locked */
            $locked = SubscriptionAddOnCharge::query()
                ->whereKey($charge->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPaid()) {
                return $locked;
            }

            $locked->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
                'failure_reason' => null,
            ])->save();

            match ($locked->type) {
                SubscriptionAddOnCharge::TYPE_EXTRA_BRANCH => $this->activateExtraBranch($locked),
                SubscriptionAddOnCharge::TYPE_EXTRA_DESIGNER,
                SubscriptionAddOnCharge::TYPE_EXTRA_PRODUCTION => $this->activateStaffAssignment($locked),
                default => null,
            };

            return $locked->fresh() ?? $locked;
        });
    }

    public function markChargeFailed(SubscriptionAddOnCharge $charge, string $reason): void
    {
        if ($charge->isPaid()) {
            return;
        }

        $charge->forceFill([
            'status' => 'failed',
            'failed_at' => now(),
            'failure_reason' => Str::limit($reason, 255, ''),
        ])->save();
    }

    private function activateExtraBranch(SubscriptionAddOnCharge $charge): void
    {
        if ($charge->branch_id === null) {
            return;
        }

        $branch = Branch::withoutGlobalScopes()
            ->whereKey($charge->branch_id)
            ->where('tenant_id', $charge->tenant_id)
            ->lockForUpdate()
            ->first();

        if ($branch === null) {
            return;
        }

        if ($branch->isPending()) {
            $branch->forceFill([
                'status' => 'live',
                'activated_at' => now(),
            ])->save();
        }

        $subscription = Subscription::query()
            ->where('tenant_id', $charge->tenant_id)
            ->lockForUpdate()
            ->first();

        if ($subscription !== null) {
            $subscription->forceFill([
                'extra_branches' => (int) $subscription->extra_branches + max(1, (int) $charge->quantity),
                'last_payment_reference' => $charge->reference,
            ])->save();
        }
    }

    private function activateStaffAssignment(SubscriptionAddOnCharge $charge): void
    {
        if ($charge->staff_branch_assignment_id === null) {
            return;
        }

        $assignment = StaffBranchAssignment::query()
            ->whereKey($charge->staff_branch_assignment_id)
            ->where('tenant_id', $charge->tenant_id)
            ->lockForUpdate()
            ->first();

        if ($assignment === null) {
            return;
        }

        $assignment->activate();
    }
}
