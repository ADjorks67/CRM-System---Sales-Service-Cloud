<?php

namespace App\Http\Controllers\Insights;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ShopReportPreset;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Insights\ShopInsightsService;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class InsightsController extends Controller
{
    public function index(Request $request, ShopInsightsService $insights, EntitlementService $entitlements, ActiveBranch $activeBranch): View
    {
        $user = $request->user();
        $company = $user?->company;
        abort_unless($company !== null, 403);

        $branchId = $this->authorizedInsightsBranchId($user, $entitlements, $activeBranch);

        $period = $request->string('period')->toString() ?: 'month';
        $from = $request->filled('from') ? Carbon::parse($request->string('from')->toString()) : null;
        $to = $request->filled('to') ? Carbon::parse($request->string('to')->toString()) : null;

        $data = $insights->forShop($company, $period, $from, $to, $branchId);
        $hasGrowth = $entitlements->hasGrowth($company);
        $isOwner = $user->isShopOwner();

        return view('insights.index', [
            'shop' => $company,
            'period' => $period,
            'insights' => $data,
            'showBranches' => $isOwner && $branchId === null && $company->branches()->count() > 1,
            'hasGrowth' => $hasGrowth && $isOwner,
            'branchScoped' => $branchId !== null,
            'savedPresets' => $hasGrowth && $isOwner
                ? ShopReportPreset::query()
                    ->where('user_id', $user->id)
                    ->where('report_key', 'insights')
                    ->latest()
                    ->get()
                : collect(),
        ]);
    }

    public function weekly(Request $request, ShopInsightsService $insights, EntitlementService $entitlements, ActiveBranch $activeBranch): View
    {
        $user = $request->user();
        $company = $user?->company;
        abort_unless($company !== null, 403);

        $branchId = $this->authorizedInsightsBranchId($user, $entitlements, $activeBranch);
        $data = $insights->forShop($company, 'week', null, null, $branchId);

        return view('insights.weekly', [
            'shop' => $company,
            'insights' => $data,
            'branchScoped' => $branchId !== null,
            'reportGeneratedAt' => Carbon::now('Africa/Accra'),
            'reportBranch' => $branchId !== null ? Branch::query()->find($branchId) : null,
            'showBranches' => $user->isShopOwner() && $branchId === null && $company->branches()->count() > 1,
        ]);
    }

    private function authorizedInsightsBranchId(?User $user, EntitlementService $entitlements, ActiveBranch $activeBranch): ?int
    {
        abort_unless($user !== null && $user->company_id !== null, 403);

        if ($user->isShopOwner()) {
            return $activeBranch->idFor($user);
        }

        abort_unless(
            $entitlements->hasGrowth($user->company)
                && $user->hasRole(RoleSlug::BranchManager)
                && $user->branch_id !== null,
            403
        );

        return (int) $user->branch_id;
    }
}
