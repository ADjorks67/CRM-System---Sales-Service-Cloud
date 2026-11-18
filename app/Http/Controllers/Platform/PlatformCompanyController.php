<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function updateCompliance(Request $request, Company $company, TenantContext $tenants): RedirectResponse
    {
        $data = $request->validate([
            'dpc_registration_status' => ['required', 'in:not_started,submitted,confirmed'],
            'dpc_registration_note' => ['nullable', 'string', 'max:500'],
        ]);

        $tenants->runWithoutTenant(function () use ($company, $data): void {
            $settings = $company->settings ?? [];
            $settings['dpc_registration_status'] = $data['dpc_registration_status'];
            $settings['dpc_registration_note'] = $data['dpc_registration_note'] ?? null;
            $settings['dpc_registration_updated_at'] = now()->toIso8601String();
            $company->forceFill(['settings' => $settings])->save();
        });

        return back()->with('success', 'DPC registration status saved for '.$company->name.'.');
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
