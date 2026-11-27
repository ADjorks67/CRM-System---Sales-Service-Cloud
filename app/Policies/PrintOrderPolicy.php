<?php

namespace App\Policies;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;

class PrintOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->company_id !== null;
    }

    public function view(User $user, PrintOrder $printOrder): bool
    {
        return $this->canAccessOrder($user, $printOrder);
    }

    public function create(User $user): bool
    {
        return $user->company_id !== null
            && ! $user->hasRole(RoleSlug::Designer);
    }

    public function update(User $user, PrintOrder $printOrder): bool
    {
        if (! $this->sameTenant($user, $printOrder) || $this->isClosed($printOrder)) {
            return false;
        }

        if ($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant) || $user->hasRole(RoleSlug::BranchManager)) {
            return $this->canAccessOrder($user, $printOrder);
        }

        return $user->hasRole(RoleSlug::Designer)
            && (int) $printOrder->assigned_to_user_id === (int) $user->id;
    }

    public function transitionStatus(User $user, PrintOrder $printOrder, PrintOrderStatus $status): bool
    {
        if (! $this->sameTenant($user, $printOrder)) {
            return false;
        }

        if ($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant) || $user->hasRole(RoleSlug::BranchManager)) {
            return $this->canAccessOrder($user, $printOrder);
        }

        if ($user->hasRole(RoleSlug::SystemAdministrator) && $status === PrintOrderStatus::Confirmed) {
            return $this->canAccessOrder($user, $printOrder);
        }

        if ((int) $printOrder->assigned_to_user_id !== (int) $user->id) {
            return false;
        }

        if ($user->hasRole(RoleSlug::Designer)) {
            return in_array($status, [PrintOrderStatus::AwaitingApproval, PrintOrderStatus::NeedsInformation], true);
        }

        return $user->hasRole(RoleSlug::Production)
            && in_array($status, [PrintOrderStatus::Production, PrintOrderStatus::ReadyForCollection], true);
    }

    public function confirmDeadline(User $user, PrintOrder $printOrder): bool
    {
        return ! $this->isClosed($printOrder)
            && $this->canAccessOrder($user, $printOrder)
            && ($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant) || $user->hasRole(RoleSlug::BranchManager));
    }

    public function confirmPrice(User $user, PrintOrder $printOrder): bool
    {
        if ($this->isClosed($printOrder) || ! $this->canAccessOrder($user, $printOrder)) {
            return false;
        }

        $canConfirmPrice = $user->isShopOwner()
            || $user->hasRole(RoleSlug::ShopAssistant)
            || $user->hasRole(RoleSlug::BranchManager)
            || $user->hasRole(RoleSlug::SystemAdministrator);
        if (! $canConfirmPrice) {
            return false;
        }

        return ! $printOrder->payments()->exists()
            || $user->isShopOwner()
            || $user->hasRole(RoleSlug::SystemAdministrator);
    }

    public function managePayments(User $user, PrintOrder $printOrder): bool
    {
        if (! $this->canAccessOrder($user, $printOrder)) {
            return false;
        }

        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

        if ($slug === RoleSlug::ShopAssistant) {
            return ! app(EntitlementService::class)->hasGrowth($user->company)
                && $this->canAccessOrder($user, $printOrder);
        }

        return $slug !== null && $slug->canManagePayments();
    }

    public function downloadFiles(User $user, PrintOrder $printOrder): bool
    {
        return ! $user->hasRole(RoleSlug::Cashier)
            && ! $user->hasRole(RoleSlug::Production)
            && $this->canAccessOrder($user, $printOrder);
    }

    public function assign(User $user, PrintOrder $printOrder): bool
    {
        if (! $this->sameTenant($user, $printOrder)) {
            return false;
        }

        if ($user->isShopOwner()) {
            return true;
        }

        return $user->hasRole(RoleSlug::BranchManager)
            && $user->branch_id !== null
            && (int) $user->branch_id === (int) $printOrder->branch_id;
    }

    public function reopen(User $user, PrintOrder $printOrder): bool
    {
        return $this->sameTenant($user, $printOrder)
            && $this->isClosed($printOrder)
            && ($user->isShopOwner() || $user->hasRole(RoleSlug::SystemAdministrator));
    }

    private function canAccessOrder(User $user, PrintOrder $printOrder): bool
    {
        if (! $this->sameTenant($user, $printOrder)) {
            return false;
        }

        if ($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant)) {
            return true;
        }

        if ($user->hasRole(RoleSlug::BranchManager)) {
            return $user->branch_id !== null
                && (int) $user->branch_id === (int) $printOrder->branch_id;
        }

        if ($user->hasRole(RoleSlug::Designer) || $user->hasRole(RoleSlug::Production)) {
            return (int) $printOrder->assigned_to_user_id === (int) $user->id;
        }

        if ($user->hasRole(RoleSlug::Cashier)) {
            return $user->branch_id !== null
                && (int) $user->branch_id === (int) $printOrder->branch_id;
        }

        return false;
    }

    private function sameTenant(User $user, PrintOrder $printOrder): bool
    {
        return $user->company_id !== null
            && (int) $user->company_id === (int) $printOrder->tenant_id;
    }

    private function isClosed(PrintOrder $printOrder): bool
    {
        return in_array($printOrder->status, [PrintOrderStatus::Completed, PrintOrderStatus::Cancelled], true);
    }
}
