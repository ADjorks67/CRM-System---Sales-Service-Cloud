<?php

namespace App\Policies;

use App\Enums\RoleSlug;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isPlatformAdmin($user) || $this->canManageTeam($user);
    }

    public function view(User $user, User $model): bool
    {
        if ($this->isPlatformAdmin($user)) {
            return true;
        }

        return $this->canManageTeam($user)
            && $user->company_id !== null
            && (int) $user->company_id === (int) $model->company_id;
    }

    public function create(User $user): bool
    {
        return $this->isPlatformAdmin($user) || $this->canManageTeam($user);
    }

    public function update(User $user, User $model): bool
    {
        if ($this->isPlatformAdmin($user)) {
            return true;
        }

        return $this->isShopOwner($user)
            && $user->company_id !== null
            && (int) $user->company_id === (int) $model->company_id;
    }

    public function delete(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return false;
        }

        if ($this->isPlatformAdmin($user)) {
            return true;
        }

        return $this->isShopOwner($user)
            && $user->company_id !== null
            && (int) $user->company_id === (int) $model->company_id
            && ! $model->hasRole(RoleSlug::ShopOwner);
    }

    /**
     * Who may grant or revoke the per-user payment flags. Shop owners for
     * any staff account in their shop; branch managers only for staff in
     * their own branch. Owners and the platform admin are excluded — owner
     * always has these abilities.
     */
    public function managePaymentPermissions(User $user, User $model): bool
    {
        if ($user->company_id === null
            || (int) $user->company_id !== (int) $model->company_id
            || (int) $user->id === (int) $model->id
            || $model->hasRole(RoleSlug::ShopOwner)
        ) {
            return false;
        }

        if ($this->isShopOwner($user)) {
            return true;
        }

        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

        return $slug === RoleSlug::BranchManager
            && $user->branch_id !== null
            && (int) $user->branch_id === (int) $model->branch_id;
    }

    public function invite(User $user): bool
    {
        if ($user->company_id === null) {
            return false;
        }

        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

        return $slug !== null && $slug->canInviteStaff();
    }

    private function isPlatformAdmin(User $user): bool
    {
        return $user->company_id === null && $user->hasRole(RoleSlug::SystemAdministrator);
    }

    private function isShopOwner(User $user): bool
    {
        return $user->company_id !== null && $user->hasRole(RoleSlug::ShopOwner);
    }

    private function canManageTeam(User $user): bool
    {
        if ($user->company_id === null) {
            return false;
        }

        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

        return $slug !== null && $slug->canManageTeam();
    }
}
