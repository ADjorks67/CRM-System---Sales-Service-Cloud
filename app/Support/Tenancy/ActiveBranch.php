<?php

namespace App\Support\Tenancy;

use App\Enums\RoleSlug;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Resolves the branch a user is currently scoped to.
 *
 * Branch Manager and Cashier staff are pinned to their assigned branch.
 * The Shop Owner may narrow the whole business to one branch via the
 * topbar selector (session); no selection means "All branches".
 * Shop Assistants and Designer/Production staff are company- or
 * assignment-scoped and get no branch filter here.
 */
class ActiveBranch
{
    /** @var array<int, Collection<int, int>> */
    private array $validBranchIds = [];

    public function idFor(User $user): ?int
    {
        if ($user->hasRole(RoleSlug::BranchManager) || $user->hasRole(RoleSlug::Cashier)) {
            return $user->branch_id !== null ? (int) $user->branch_id : null;
        }

        if (! $user->isShopOwner()) {
            return null;
        }

        if (! request()->hasSession()) {
            return null;
        }

        $raw = session(BranchSwitchController::SESSION_KEY);

        if ($raw === null || $raw === '') {
            return null;
        }

        $branchId = (int) $raw;

        if ($this->isSelectable($branchId, (int) $user->company_id)) {
            return $branchId;
        }

        // Stale selection (branch deleted, deactivated or foreign): fall back
        // to All branches instead of silently filtering on a bad id.
        session()->forget(BranchSwitchController::SESSION_KEY);

        return null;
    }

    /**
     * A branch the owner may select: live (or legacy null status) and owned
     * by the given business.
     */
    public function isSelectable(int $branchId, int $tenantId): bool
    {
        return Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereKey($branchId)
            ->where(function (Builder $query): void {
                $query->where('status', 'live')->orWhereNull('status');
            })
            ->exists();
    }

    /**
     * Ids of every branch belonging to the business. Orders pointing at a
     * missing or foreign branch are treated as Unassigned and never counted.
     *
     * @return Collection<int, int>
     */
    public function validBranchIdsFor(int $tenantId): Collection
    {
        return $this->validBranchIds[$tenantId] ??= Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->pluck('id');
    }

    /**
     * Restrict an orders query to valid branches of the business, optionally
     * narrowed to a single branch.
     */
    public function applyToOrders(Builder $query, ?int $branchId, int $tenantId): Builder
    {
        $query->whereIn('branch_id', $this->validBranchIdsFor($tenantId));

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query;
    }

    /**
     * Payments carry no branch of their own: scope them through their
     * order's branch.
     */
    public function applyToPayments(Builder $query, ?int $branchId, int $tenantId): Builder
    {
        return $query->whereHas('printOrder', function (Builder $orders) use ($branchId, $tenantId): void {
            $orders->withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $this->validBranchIdsFor($tenantId));

            if ($branchId !== null) {
                $orders->where('branch_id', $branchId);
            }
        });
    }
}
