<?php

namespace App\Support;

use App\Enums\RoleSlug;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;

class RelataHome
{
    public static function url(?User $user = null): string
    {
        $user ??= auth()->user();

        if (! $user instanceof User || $user->company_id === null) {
            return route('welcome');
        }

        $company = $user->company;
        $hasGrowth = $company !== null && app(EntitlementService::class)->hasGrowth($company);

        if ($hasGrowth) {
            if ($user->hasRole(RoleSlug::BranchManager)) {
                return route('growth.branch');
            }
            if ($user->hasRole(RoleSlug::Designer)) {
                return route('growth.design');
            }
            if ($user->hasRole(RoleSlug::Production)) {
                return route('growth.production');
            }
            if ($user->hasRole(RoleSlug::Cashier)) {
                return route('growth.cashier');
            }
            if ($user->isShopOwner()) {
                return route('growth.dashboard');
            }
        }

        return route('today');
    }
}
