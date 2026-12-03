<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Enums\RoleSlug;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Models\Branch;
use App\Models\User;
use App\Services\Payments\ManualPaymentGateway;
use App\Support\Tenancy\ActiveBranch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(ActiveBranch::class);
        $this->app->bind(PaymentGateway::class, ManualPaymentGateway::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            if (config('app.debug')) {
                Log::warning('APP_DEBUG is enabled in production. Set APP_DEBUG=false to avoid exposing sensitive details.');
            }
            if (! config('session.secure')) {
                Log::warning('Session cookies are not secure in production. Set SESSION_SECURE_COOKIE=true (and serve the app over HTTPS).');
            }
        }

        Model::preventLazyLoading(! $this->app->isProduction() && ! $this->app->runningUnitTests());

        View::composer('components.layout.topbar', function ($view): void {
            $user = auth()->user();
            $liveBranches = collect();
            $activeBranchId = null;

            if ($user instanceof User && $user->isShopOwner()) {
                $liveBranches = Branch::query()
                    ->where('tenant_id', $user->company_id)
                    ->where(function ($q): void {
                        $q->where('status', 'live')->orWhereNull('status');
                    })
                    ->orderByDesc('is_primary')
                    ->orderBy('name')
                    ->get(['id', 'name', 'is_primary']);

                $activeBranchId = session(BranchSwitchController::SESSION_KEY);
                if ($activeBranchId !== null && ! $liveBranches->contains('id', (int) $activeBranchId)) {
                    session()->forget(BranchSwitchController::SESSION_KEY);
                    $activeBranchId = null;
                }
            }

            $view->with([
                'liveBranches' => $liveBranches,
                'activeBranchId' => $activeBranchId,
            ]);
        });

        Relation::enforceMorphMap([
            'user' => User::class,
        ]);

        // FR-AUTH-001: optional remember-me lasts 30 days.
        Auth::resolved(function ($auth): void {
            $guard = $auth->guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration(60 * 24 * 30);
            }
        });

        Gate::before(function (User $user, string $ability): ?bool {
            if (str_contains($ability, '.')) {
                return $user->hasPermission($ability) ?: null;
            }

            return null;
        });

        Gate::define('permission', function (User $user, string $permission): bool {
            return $user->hasPermission($permission);
        });

        // Platform admins and shop staff who may handle privacy requests.
        Gate::define('manageGdpr', function (User $user): bool {
            return $user->hasRole(RoleSlug::SystemAdministrator)
                || ($user->company_id !== null
                    && ($user->isShopOwner() || $user->hasRole(RoleSlug::ShopAssistant)));
        });

        // Anonymizing personal data is irreversible: owners and platform
        // admins only.
        Gate::define('manageGdprAnonymize', function (User $user): bool {
            return $user->hasRole(RoleSlug::SystemAdministrator)
                || ($user->company_id !== null && $user->isShopOwner());
        });
    }
}
