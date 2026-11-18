<?php

namespace App\Services\Entitlements;

use App\Enums\PlanTier;
use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\StaffInvitation;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class EntitlementService
{
    public function __construct(private readonly PlanCatalog $catalog) {}

    /**
     * Create or reuse a pending subscription for onboarding (no access until paid).
     */
    public function ensurePendingSubscription(Company $company, string $planCode = 'starter'): Subscription
    {
        $plan = $this->catalog->findByCode($planCode)
            ?? $this->catalog->findByCode('starter');

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan' => 'No Relata plans are configured.',
            ]);
        }

        $existing = Subscription::query()->where('tenant_id', $company->id)->first();
        if ($existing) {
            if ($existing->status !== SubscriptionStatus::Active->value) {
                $existing->forceFill([
                    'plan_id' => $plan->id,
                    'status' => SubscriptionStatus::Pending->value,
                ])->save();
            }

            return $existing->fresh(['plan']) ?? $existing;
        }

        return Subscription::query()->create([
            'tenant_id' => $company->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending->value,
            'extra_branches' => 0,
        ]);
    }

    /**
     * Test/dev helper: create an active Starter subscription without Paystack.
     * Production activation must go through verified Paystack payment.
     */
    public function ensureStarterSubscription(Company $company): Subscription
    {
        $existing = Subscription::query()->where('tenant_id', $company->id)->first();
        if ($existing && $existing->status === SubscriptionStatus::Active->value) {
            return $existing->loadMissing('plan');
        }

        $plan = $this->catalog->findByCode('starter') ?? Plan::query()->firstOrCreate(
            ['code' => 'starter'],
            [
                'name' => 'Starter',
                'tier' => PlanTier::Starter->value,
                'branch_limit' => 1,
                'storage_limit_gb' => 5,
                'monthly_order_limit' => 300,
                'staff_limit' => (int) config('relata.plans.starter.staff_limit', 1),
                'price_ghs' => (float) config('relata.plans.starter.price_ghs', 60),
                'currency' => 'GHS',
                'billing_interval' => 'monthly',
                'is_active' => true,
                'checkout_enabled' => true,
            ],
        );

        if ($existing) {
            $existing->forceFill([
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active->value,
                'starts_at' => now(),
                'ends_at' => now()->addDays((int) config('relata.billing.period_days', 30)),
                'renews_at' => now()->addDays((int) config('relata.billing.period_days', 30)),
            ])->save();

            return $existing->fresh(['plan']) ?? $existing;
        }

        return Subscription::query()->create([
            'tenant_id' => $company->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays((int) config('relata.billing.period_days', 30)),
            'renews_at' => now()->addDays((int) config('relata.billing.period_days', 30)),
            'extra_branches' => 0,
        ]);
    }

    public function subscriptionFor(Company $company): ?Subscription
    {
        return Subscription::query()->with('plan')->where('tenant_id', $company->id)->first();
    }

    public function hasActiveSubscription(Company $company): bool
    {
        $subscription = $this->subscriptionFor($company);

        return $subscription !== null
            && $subscription->status === SubscriptionStatus::Active->value
            && ($subscription->ends_at === null || $subscription->ends_at->isFuture());
    }

    public function activeTier(Company $company): ?string
    {
        if (! $this->hasActiveSubscription($company)) {
            return null;
        }

        return $this->subscriptionFor($company)?->plan?->tier
            ?? $this->subscriptionFor($company)?->plan?->code;
    }

    public function hasGrowth(Company $company): bool
    {
        if (! $this->hasActiveSubscription($company)) {
            return false;
        }

        $tier = $this->activeTier($company);

        return $tier === PlanTier::Growth->value || $tier === 'growth';
    }

    public function assertActiveSubscription(Company $company): void
    {
        if (! $this->hasActiveSubscription($company)) {
            throw ValidationException::withMessages([
                'subscription' => 'An active Relata subscription is required. Complete payment to continue.',
            ]);
        }
    }

    public function assertGrowth(Company $company): void
    {
        $this->assertActiveSubscription($company);

        if (! $this->hasGrowth($company)) {
            throw ValidationException::withMessages([
                'plan' => 'This feature requires an active Growth plan.',
            ]);
        }
    }

    public function assertCanCreateBranch(Company $company): void
    {
        $this->assertActiveSubscription($company);
        $subscription = $this->subscriptionFor($company);
        if ($subscription === null) {
            throw ValidationException::withMessages([
                'branch' => 'Subscription is not active.',
            ]);
        }

        $live = Branch::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('status', 'live')
            ->count();
        $pending = Branch::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('status', 'pending')
            ->count();
        $allowance = $this->maxBranchCount($subscription);
        $price = (int) config('relata.growth.extra_branch_price_ghs', config('relata.extra_branch_price_ghs', 30));

        if ($this->hasGrowth($company)) {
            // Within paid/included live capacity.
            if ($live < $allowance) {
                return;
            }

            // One pending add-on checkout at a time when live capacity is full.
            if ($live >= $allowance && $pending === 0) {
                return;
            }

            throw ValidationException::withMessages([
                'branch' => "Branch capacity reached. Pay GH₵{$price}/month per extra live branch after confirming the add-on, or deactivate an unused location.",
            ]);
        }

        // Starter: hard cap includes pending unpaid extras.
        if (($live + $pending) < $allowance) {
            return;
        }

        throw ValidationException::withMessages([
            'branch' => "Branch limit reached for Starter (1 included plus up to {$this->starterExtraBranchLimit()} extras at GH₵{$price}/month). Upgrade to Growth for more locations.",
        ]);
    }

    /**
     * Starter allows owner + staff_limit assistants.
     * Growth uses plan staff_limit across all non-owner roles.
     */
    public function assertCanCreateAssistant(Company $company): void
    {
        $this->assertCanInviteStaff($company, RoleSlug::ShopAssistant);
    }

    public function assertCanCreateStaff(Company $company, ?RoleSlug $role = null): void
    {
        $this->assertCanInviteStaff($company, $role);
    }

    public function assertCanInviteStaff(Company $company, ?RoleSlug $role = null): void
    {
        $this->assertActiveSubscription($company);

        $subscription = $this->subscriptionFor($company);
        $subscription?->loadMissing('plan');
        $staffLimit = $this->staffLimitFor($company);

        if ($role !== null && $role->isGrowthStaffRole() && ! $this->hasGrowth($company)) {
            throw ValidationException::withMessages([
                'role_id' => 'That role requires an active Growth plan.',
            ]);
        }

        if (! $this->hasGrowth($company) && $role !== null && $role !== RoleSlug::ShopAssistant) {
            throw ValidationException::withMessages([
                'role_id' => 'Starter shops may invite Shop Assistants only. Upgrade to Growth for more roles.',
            ]);
        }

        $staffCount = User::query()
            ->where('company_id', $company->id)
            ->whereHas('role', fn ($q) => $q->where('slug', '!=', RoleSlug::ShopOwner->value))
            ->count();

        $pendingInvites = StaffInvitation::query()
            ->where('tenant_id', $company->id)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->count();

        if (($staffCount + $pendingInvites) >= $staffLimit) {
            $planName = $subscription?->plan?->name ?? 'This plan';
            $message = "{$planName} includes up to {$staffLimit} staff seat(s). Remove a user, revoke a pending invite, or upgrade your plan.";
            throw ValidationException::withMessages([
                'email' => $message,
                'role_id' => $message,
            ]);
        }
    }

    public function staffLimitFor(Company $company): int
    {
        $subscription = $this->subscriptionFor($company);
        $subscription?->loadMissing('plan');

        if ($subscription?->plan?->staff_limit !== null) {
            return max(0, (int) $subscription->plan->staff_limit);
        }

        return $this->hasGrowth($company)
            ? $this->growthStaffLimit()
            : $this->assistantLimit();
    }

    public function growthStaffLimit(): int
    {
        return max(1, (int) config('relata.growth_staff_limit', 25));
    }

    public function assistantLimit(): int
    {
        return max(0, (int) config('relata.assistant_limit', 2));
    }

    public function starterExtraBranchLimit(): int
    {
        return max(0, (int) config('relata.starter_extra_branch_limit', 2));
    }

    public function maxBranchCount(Subscription $subscription): int
    {
        $subscription->loadMissing('plan');

        return $subscription->branchAllowance();
    }

    public function assertCanAcceptUpload(Company $company, int $incomingBytes): void
    {
        $this->assertActiveSubscription($company);
        $subscription = $this->subscriptionFor($company);
        if ($subscription === null) {
            throw ValidationException::withMessages([
                'files' => 'Subscription is not active.',
            ]);
        }

        $limitBytes = $subscription->plan->storage_limit_gb * 1024 * 1024 * 1024;
        $used = (int) OrderFile::withoutGlobalScopes()->where('tenant_id', $company->id)->sum('size_bytes');

        if ($used + $incomingBytes > $limitBytes) {
            throw ValidationException::withMessages([
                'files' => 'Shop storage limit reached.',
            ]);
        }

        $monthCount = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        if ($monthCount >= $subscription->plan->monthly_order_limit) {
            throw ValidationException::withMessages([
                'order' => 'Monthly order limit reached for this plan.',
            ]);
        }
    }
}
