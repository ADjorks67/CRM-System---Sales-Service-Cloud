<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\ShopSetupWizardRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ShopSetupWizardController extends Controller
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function edit(): View|RedirectResponse
    {
        $company = $this->company();

        if ($company->setup_completed) {
            return redirect()->route('today');
        }

        return view('setup.wizard', [
            'company' => $company,
            'branch' => $company->primaryBranch(),
            'orderUrl' => $company->slug
                ? route('public.orders.create', ['shop' => $company->slug])
                : null,
        ]);
    }

    public function update(ShopSetupWizardRequest $request): RedirectResponse
    {
        $company = $this->company();

        $this->tenants->runAs((int) $company->id, function () use ($request, $company): void {
            DB::transaction(function () use ($request, $company): void {
                $slug = Str::slug($request->string('slug')->toString());

                $settings = $company->settings ?? [];
                $settings['opening_hours'] = $request->input('opening_hours');
                $settings['momo_network'] = $request->input('momo_network');
                $settings['momo_number'] = $request->input('momo_number');
                $settings['momo_account_name'] = $request->input('momo_account_name');

                $company->fill([
                    'name' => $request->string('shop_name')->toString(),
                    'slug' => $slug,
                    'setup_completed' => true,
                    'settings' => $settings,
                ])->save();

                $branch = $company->primaryBranch();

                if ($branch === null) {
                    Branch::query()->create([
                        'tenant_id' => $company->id,
                        'name' => $request->string('branch_name')->toString(),
                        'slug' => 'main',
                        'is_primary' => true,
                        'phone' => $request->input('branch_phone'),
                        'city' => $request->input('branch_city'),
                    ]);
                } else {
                    $branch->fill([
                        'name' => $request->string('branch_name')->toString(),
                        'phone' => $request->input('branch_phone'),
                        'city' => $request->input('branch_city'),
                    ])->save();
                }
            });
        });

        return redirect()
            ->route('today')
            ->with('success', 'Setup complete. Share your public order link with customers.');
    }

    private function company(): Company
    {
        /** @var Company $company */
        $company = Company::query()->findOrFail(auth()->user()->company_id);

        return $company;
    }
}
