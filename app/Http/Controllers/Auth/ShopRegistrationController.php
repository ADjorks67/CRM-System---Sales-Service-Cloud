<?php

namespace App\Http\Controllers\Auth;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ShopRegistrationRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Entitlements\PlanCatalog;
use App\Services\PasswordHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShopRegistrationController extends Controller
{
    public function __construct(
        private readonly PasswordHistoryService $passwordHistory,
        private readonly EntitlementService $entitlements,
        private readonly PlanCatalog $catalog,
    ) {}

    public function create(): View
    {
        $this->catalog->syncFromConfig();

        return view('auth.register-shop', [
            'plans' => $this->catalog->purchasablePlans(),
            'starter' => $this->catalog->findByCode('starter'),
            'growth' => $this->catalog->findByCode('growth'),
            'growthAvailable' => $this->catalog->growthAvailable(),
        ]);
    }

    public function store(ShopRegistrationRequest $request): RedirectResponse
    {
        $plainPassword = $request->string('password')->toString();
        $planCode = $request->string('plan_code')->toString() ?: 'starter';

        $user = DB::transaction(function () use ($request, $plainPassword, $planCode): User {
            $role = Role::query()->where('slug', RoleSlug::ShopOwner->value)->first();

            if ($role === null) {
                throw new \RuntimeException('Shop owner role is missing. Run RolePermissionSeeder before registration.');
            }

            $company = Company::query()->create([
                'name' => $request->string('shop_name')->toString(),
                'phone' => $request->string('phone')->toString(),
                'setup_completed' => false,
                'accepted_terms_version' => config('relata.legal.terms.version'),
                'accepted_terms_at' => now(),
            ]);

            Branch::withoutGlobalScopes()->create([
                'tenant_id' => $company->id,
                'name' => 'Main',
                'slug' => 'main',
                'is_primary' => true,
                'phone' => $request->string('phone')->toString(),
            ]);

            $user = User::query()->create([
                'company_id' => $company->id,
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => $plainPassword,
                'role_id' => $role->id,
                'is_active' => true,
                'must_change_password' => false,
                'accepted_terms_version' => config('relata.legal.terms.version'),
                'accepted_terms_at' => now(),
                'email_verified_at' => null,
            ]);

            $this->passwordHistory->store($user, $plainPassword);

            // Plan selection is not payment. Subscription stays pending until Paystack verifies.
            $this->entitlements->ensurePendingSubscription($company, $planCode);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        $user->sendEmailVerificationNotification();

        return redirect()
            ->route('verification.notice')
            ->with('success', 'Shop created. Verify your email, then complete Paystack checkout to activate Relata.');
    }
}
