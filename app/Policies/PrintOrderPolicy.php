<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\PrintOrder;
use App\Models\User;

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
        return $this->canAccessOrder($user, $printOrder);
    }

    public function confirmDeadline(User $user, PrintOrder $printOrder): bool
    {
        return $this->canAccessOrder($user, $printOrder)
            && ! $user->hasRole(RoleSlug::Cashier);
    }

    public function confirmPrice(User $user, PrintOrder $printOrder): bool
    {
        return $this->canAccessOrder($user, $printOrder)
            && ($user->isShopOwner()
                || $user->hasRole(RoleSlug::ShopAssistant)
                || $user->hasRole(RoleSlug::BranchManager));
    }

    public function managePayments(User $user, PrintOrder $printOrder): bool
    {
        if (! $this->canAccessOrder($user, $printOrder)) {
            return false;
        }

        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

        return $slug !== null && $slug->canManagePayments();
    }

    public function downloadFiles(User $user, PrintOrder $printOrder): bool
    {
        return $this->canAccessOrder($user, $printOrder);
    }

    public function assign(User $user, PrintOrder $printOrder): bool
    {
        return $this->sameTenant($user, $printOrder)
            && ($user->isShopOwner() || $user->hasRole(RoleSlug::BranchManager));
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
            return (int) $printOrder->assigned_to_user_id === (int) $user->id
                || ($user->branch_id !== null && (int) $user->branch_id === (int) $printOrder->branch_id);
        }

        if ($user->hasRole(RoleSlug::Cashier)) {
            return $user->branch_id === null
                || (int) $user->branch_id === (int) $printOrder->branch_id;
        }

        return false;
    }

    private function sameTenant(User $user, PrintOrder $printOrder): bool
    {
        return $user->company_id !== null
            && (int) $user->company_id === (int) $printOrder->tenant_id;
    }
}
