<?php

namespace App\Services\Billing;

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\StaffBranchAssignment;
use App\Services\Entitlements\EntitlementService;

class GrowthStaffBillingCalculator
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * @return array{
     *   base_monthly_ghs: float,
     *   extra_branches_monthly_ghs: float,
     *   extra_staff_monthly_ghs: float,
     *   subscription_monthly_ghs: float,
     *   live_branch_count: int,
     *   included_branches: int,
     *   chargeable_extra_branches: int,
     *   rows: list<array{
     *     branch_id: int,
     *     branch_name: string,
     *     role_slug: string,
     *     included: int,
     *     active: int,
     *     chargeable: int,
     *     unit_price_ghs: float,
     *     monthly_ghs: float
     *   }>
     * }
     */
    public function summarize(Company $company): array
    {
        $subscription = $this->entitlements->subscriptionFor($company);
        $subscription?->loadMissing('plan');

        $base = (float) ($subscription?->plan?->price_ghs ?? config('relata.plans.growth.price_ghs', 300));
        $includedBranches = (int) ($subscription?->plan?->branch_limit ?? config('relata.plans.growth.branch_limit', 10));
        $extraBranchPrice = (float) config('relata.growth.extra_branch_price_ghs', config('relata.extra_branch_price_ghs', 30));

        $liveBranches = Branch::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('status', 'live')
            ->orderBy('id')
            ->get();

        $liveCount = $liveBranches->count();
        $chargeableExtraBranches = max(0, $liveCount - $includedBranches);
        $extraBranchesMonthly = $chargeableExtraBranches * $extraBranchPrice;

        $chargeableRoles = [
            RoleSlug::Designer->value,
            RoleSlug::Production->value,
        ];

        $rows = [];
        $extraStaffMonthly = 0.0;

        foreach ($liveBranches as $branch) {
            foreach ($chargeableRoles as $roleSlug) {
                $included = (int) config("relata.growth.per_branch.allowances.{$roleSlug}", 0);
                $unitPrice = $this->extraPriceForRole($roleSlug);
                $active = StaffBranchAssignment::query()
                    ->where('tenant_id', $company->id)
                    ->where('branch_id', $branch->id)
                    ->where('is_active', true)
                    ->whereHas('role', fn ($q) => $q->where('slug', $roleSlug))
                    ->count();

                $chargeable = max(0, $active - $included);
                $monthly = $unitPrice !== null ? $chargeable * $unitPrice : 0.0;
                $extraStaffMonthly += $monthly;

                $rows[] = [
                    'branch_id' => (int) $branch->id,
                    'branch_name' => (string) $branch->name,
                    'role_slug' => $roleSlug,
                    'included' => $included,
                    'active' => $active,
                    'chargeable' => $chargeable,
                    'unit_price_ghs' => $unitPrice ?? 0.0,
                    'monthly_ghs' => $monthly,
                ];
            }
        }

        return [
            'base_monthly_ghs' => $base,
            'extra_branches_monthly_ghs' => $extraBranchesMonthly,
            'extra_staff_monthly_ghs' => $extraStaffMonthly,
            'subscription_monthly_ghs' => $base + $extraBranchesMonthly + $extraStaffMonthly,
            'live_branch_count' => $liveCount,
            'included_branches' => $includedBranches,
            'chargeable_extra_branches' => $chargeableExtraBranches,
            'rows' => $rows,
        ];
    }

    public function chargeableCountForBranchRole(Company $company, int $branchId, string $roleSlug, int $additionalPending = 0): int
    {
        $included = (int) config("relata.growth.per_branch.allowances.{$roleSlug}", 0);
        $active = StaffBranchAssignment::query()
            ->where('tenant_id', $company->id)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('slug', $roleSlug))
            ->count();

        return max(0, ($active + $additionalPending) - $included);
    }

    public function extraPriceForRole(string $roleSlug): ?float
    {
        $raw = config("relata.growth.per_branch.extra_prices_ghs.{$roleSlug}");

        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return null;
        }

        $price = (float) $raw;

        return $price > 0 ? $price : null;
    }

    public function extraBranchUnitPrice(): float
    {
        return (float) config('relata.growth.extra_branch_price_ghs', config('relata.extra_branch_price_ghs', 30));
    }
}
