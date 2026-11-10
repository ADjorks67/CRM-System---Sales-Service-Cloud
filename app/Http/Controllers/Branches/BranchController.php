<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Services\Billing\AddOnCheckoutService;
use App\Services\Billing\GrowthStaffBillingCalculator;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(EntitlementService $entitlements, GrowthStaffBillingCalculator $calculator): View
    {
        abort_if(auth()->user()?->isShopAssistant(), 403);

        $company = auth()->user()->company;
        $subscription = $entitlements->subscriptionFor($company);
        $included = (int) ($subscription?->plan?->branch_limit ?? 1);

        return view('branches.index', [
            'branches' => Branch::query()->orderByDesc('is_primary')->orderBy('name')->get(),
            'extraBranchPrice' => $calculator->extraBranchUnitPrice(),
            'canAddBranch' => $subscription !== null && $this->canOfferNewBranch($company, $entitlements),
            'maxExtras' => $entitlements->hasGrowth($company)
                ? max(0, 100)
                : (int) config('relata.starter_extra_branch_limit', 2),
            'includedBranches' => $included,
            'isGrowth' => $entitlements->hasGrowth($company),
        ]);
    }

    public function create(): View
    {
        abort_if(auth()->user()?->isShopAssistant(), 403);

        return view('branches.create');
    }

    public function store(Request $request, EntitlementService $entitlements): RedirectResponse
    {
        abort_if(auth()->user()?->isShopAssistant(), 403);

        $company = auth()->user()->company;
        $entitlements->assertCanCreateBranch($company);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:255'],
        ]);

        $subscription = $entitlements->subscriptionFor($company);
        $subscription?->loadMissing('plan');
        $currentCount = Branch::withoutGlobalScopes()->where('tenant_id', $company->id)->count();
        $included = (int) ($subscription?->plan?->branch_limit ?? 1);
        $isFirst = $currentCount === 0;
        $withinIncluded = $currentCount < $included;
        $status = ($isFirst || $withinIncluded) ? 'live' : 'pending';

        $branch = Branch::query()->create([
            ...$data,
            'tenant_id' => $company->id,
            'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(3)),
            'is_primary' => $isFirst,
            'status' => $status,
            'activated_at' => $status === 'live' ? now() : null,
        ]);

        if ($status === 'live') {
            return redirect()->route('branches.index')->with('success', 'Branch created and is live.');
        }

        return redirect()
            ->route('branches.confirm-payment.show', $branch)
            ->with('success', 'Branch created as pending. Confirm and pay the monthly add-on to make it live.');
    }

    public function edit(Branch $branch): View
    {
        abort_if(auth()->user()?->isShopAssistant(), 403);

        return view('branches.edit', compact('branch'));
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        abort_if(auth()->user()?->isShopAssistant(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:live,pending,inactive'],
        ]);

        if (! empty($data['is_primary'])) {
            Branch::query()->whereKeyNot($branch->id)->update(['is_primary' => false]);
            $data['is_primary'] = true;
        }

        // Soft-deactivate only — never destroy history via status=inactive.
        if (($data['status'] ?? null) === 'inactive') {
            $data['status'] = 'inactive';
        }

        $branch->update($data);

        return redirect()->route('branches.index')->with('success', 'Branch updated.');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        abort_if(auth()->user()?->isShopAssistant(), 403);
        abort_if($branch->is_primary, 422, 'Cannot delete the primary branch.');

        // Soft-deactivate instead of hard delete to preserve history.
        $branch->forceFill([
            'status' => 'inactive',
        ])->save();

        return redirect()->route('branches.index')->with('success', 'Branch deactivated. History is preserved.');
    }

    public function showConfirmPayment(Branch $branch, GrowthStaffBillingCalculator $calculator): View|RedirectResponse
    {
        abort_unless(auth()->user()?->isShopOwner(), 403);
        abort_unless((int) $branch->tenant_id === (int) auth()->user()->company_id, 404);

        if (! $branch->isPending()) {
            return redirect()->route('branches.index')->with('success', 'This branch is already live.');
        }

        $company = auth()->user()->company;
        $summary = $calculator->summarize($company);
        $price = $calculator->extraBranchUnitPrice();

        return view('branches.confirm-payment', [
            'branch' => $branch,
            'extraBranchPrice' => $price,
            'projectedMonthly' => $summary['subscription_monthly_ghs'] + $price,
            'summary' => $summary,
        ]);
    }

    public function confirmPayment(
        Branch $branch,
        AddOnCheckoutService $checkouts,
    ): RedirectResponse {
        abort_unless(auth()->user()?->isShopOwner(), 403);
        $company = auth()->user()->company;
        abort_unless($company !== null && (int) $branch->tenant_id === (int) $company->id, 404);
        abort_unless($branch->isPending(), 422, 'Only pending branches can be activated.');

        $result = $checkouts->startExtraBranchCheckout($company, $branch, auth()->user());

        return redirect()->away($result['authorization_url']);
    }

    private function canOfferNewBranch(Company $company, EntitlementService $entitlements): bool
    {
        try {
            $entitlements->assertCanCreateBranch($company);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }
}
