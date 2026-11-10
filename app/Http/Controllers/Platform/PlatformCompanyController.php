<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PlatformCompanyController extends Controller
{
    public function index(TenantContext $tenants): View
    {
        $companies = $tenants->runWithoutTenant(
            fn () => Company::query()->with('subscription.plan')->latest()->paginate(50)
        );

        return view('platform.companies.index', compact('companies'));
    }

    public function suspend(Company $company, TenantContext $tenants): RedirectResponse
    {
        $tenants->runWithoutTenant(function () use ($company): void {
            $company->subscription?->forceFill(['status' => 'suspended'])->save();
            $company->forceFill(['orders_paused' => true])->save();
        });

        return back()->with('success', 'Company suspended.');
    }

    public function reactivate(Company $company, TenantContext $tenants): RedirectResponse
    {
        $tenants->runWithoutTenant(function () use ($company): void {
            $company->subscription?->forceFill(['status' => 'active'])->save();
            $company->forceFill(['orders_paused' => false])->save();
        });

        return back()->with('success', 'Company reactivated.');
    }
}
