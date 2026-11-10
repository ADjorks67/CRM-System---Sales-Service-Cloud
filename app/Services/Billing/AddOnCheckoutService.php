<?php

namespace App\Services\Billing;

use App\Models\Branch;
use App\Models\Company;
use App\Models\StaffBranchAssignment;
use App\Models\Subscription;
use App\Models\SubscriptionAddOnCharge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddOnCheckoutService
{
    public function __construct(
        private readonly PaystackClient $paystack,
        private readonly GrowthStaffBillingCalculator $calculator,
    ) {}

    /**
     * @return array{charge: SubscriptionAddOnCharge, authorization_url: string}
     */
    public function startExtraBranchCheckout(Company $company, Branch $branch, User $actor): array
    {
        abort_unless((int) $branch->tenant_id === (int) $company->id, 404);
        abort_unless($branch->isPending(), 422);

        $unit = $this->calculator->extraBranchUnitPrice();
        $idempotency = 'extra_branch:'.$company->id.':'.$branch->id;

        return $this->startCheckout(
            company: $company,
            actor: $actor,
            type: SubscriptionAddOnCharge::TYPE_EXTRA_BRANCH,
            amount: $unit,
            unitPrice: $unit,
            quantity: 1,
            idempotencyKey: $idempotency,
            branchId: $branch->id,
            metadata: [
                'purpose' => 'relata_add_on',
                'add_on_type' => SubscriptionAddOnCharge::TYPE_EXTRA_BRANCH,
                'branch_id' => $branch->id,
                'tenant_id' => $company->id,
            ],
        );
    }

    /**
     * @return array{charge: SubscriptionAddOnCharge, authorization_url: string}
     */
    public function startStaffExtraCheckout(
        Company $company,
        StaffBranchAssignment $assignment,
        User $actor,
        string $roleSlug,
        int $quantity = 1,
    ): array {
        abort_unless((int) $assignment->tenant_id === (int) $company->id, 404);

        $unit = $this->calculator->extraPriceForRole($roleSlug);
        if ($unit === null) {
            throw ValidationException::withMessages([
                'role' => 'Additional charges for this role are not configured.',
            ]);
        }

        $quantity = max(1, $quantity);
        $type = $roleSlug === 'production'
            ? SubscriptionAddOnCharge::TYPE_EXTRA_PRODUCTION
            : SubscriptionAddOnCharge::TYPE_EXTRA_DESIGNER;

        $idempotency = $type.':'.$company->id.':'.$assignment->id.':'.$quantity;

        return $this->startCheckout(
            company: $company,
            actor: $actor,
            type: $type,
            amount: $unit * $quantity,
            unitPrice: $unit,
            quantity: $quantity,
            idempotencyKey: $idempotency,
            branchId: $assignment->branch_id,
            assignmentId: $assignment->id,
            roleSlug: $roleSlug,
            metadata: [
                'purpose' => 'relata_add_on',
                'add_on_type' => $type,
                'branch_id' => $assignment->branch_id,
                'assignment_id' => $assignment->id,
                'role_slug' => $roleSlug,
                'tenant_id' => $company->id,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{charge: SubscriptionAddOnCharge, authorization_url: string}
     */
    private function startCheckout(
        Company $company,
        User $actor,
        string $type,
        float $amount,
        float $unitPrice,
        int $quantity,
        string $idempotencyKey,
        ?int $branchId = null,
        ?int $assignmentId = null,
        ?string $roleSlug = null,
        array $metadata = [],
    ): array {
        if (! $this->paystack->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => 'Paystack is not configured. Set PAYSTACK_SECRET_KEY (test mode) before checkout.',
            ]);
        }

        $amountKobo = (int) round($amount * 100);
        if ($amountKobo <= 0) {
            throw ValidationException::withMessages([
                'payment' => 'Add-on price is not configured.',
            ]);
        }

        $existing = SubscriptionAddOnCharge::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing?->isPaid()) {
            throw ValidationException::withMessages([
                'payment' => 'This add-on has already been paid.',
            ]);
        }

        if ($existing?->isPending() && filled($existing->authorization_url)) {
            return [
                'charge' => $existing,
                'authorization_url' => (string) $existing->authorization_url,
            ];
        }

        $reference = 'relata_addon_'.$company->id.'_'.Str::lower(Str::random(16));

        return DB::transaction(function () use (
            $company,
            $actor,
            $type,
            $amount,
            $unitPrice,
            $quantity,
            $idempotencyKey,
            $branchId,
            $assignmentId,
            $roleSlug,
            $metadata,
            $amountKobo,
            $reference,
            $existing,
        ): array {
            $subscriptionId = Subscription::query()->where('tenant_id', $company->id)->value('id');

            $charge = $existing ?? SubscriptionAddOnCharge::query()->create([
                'tenant_id' => $company->id,
                'subscription_id' => $subscriptionId,
                'branch_id' => $branchId,
                'staff_branch_assignment_id' => $assignmentId,
                'initiated_by_user_id' => $actor->id,
                'type' => $type,
                'role_slug' => $roleSlug,
                'quantity' => $quantity,
                'unit_price_ghs' => $unitPrice,
                'amount_ghs' => $amount,
                'currency' => 'GHS',
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'status' => 'pending',
                'metadata' => $metadata,
            ]);

            if ($existing) {
                $charge->forceFill([
                    'reference' => $reference,
                    'amount_ghs' => $amount,
                    'unit_price_ghs' => $unitPrice,
                    'quantity' => $quantity,
                    'status' => 'pending',
                    'failure_reason' => null,
                    'metadata' => $metadata,
                ])->save();
            }

            if ($subscriptionId !== null) {
                $charge->forceFill(['subscription_id' => $subscriptionId])->save();
            }

            $initialized = $this->paystack->initializeTransaction([
                'email' => $actor->email,
                'amount' => $amountKobo,
                'currency' => 'GHS',
                'reference' => $charge->reference,
                'callback_url' => route('billing.addon.callback'),
                'metadata' => array_merge($metadata, [
                    'charge_id' => $charge->id,
                    'purpose' => 'relata_add_on',
                ]),
            ]);

            $charge->forceFill([
                'paystack_access_code' => $initialized['access_code'],
                'authorization_url' => $initialized['authorization_url'],
            ])->save();

            return [
                'charge' => $charge,
                'authorization_url' => $initialized['authorization_url'],
            ];
        });
    }
}
