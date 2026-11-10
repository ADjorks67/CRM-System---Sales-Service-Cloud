<?php

namespace App\Http\Controllers\Insights;

use App\Http\Controllers\Controller;
use App\Models\ShopReportPreset;
use App\Services\Entitlements\EntitlementService;
use App\Services\Insights\ShopInsightsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class InsightsController extends Controller
{
    public function index(Request $request, ShopInsightsService $insights, EntitlementService $entitlements): View
    {
        $company = $request->user()?->company;
        abort_unless($company !== null, 403);
        abort_unless($request->user()?->isShopOwner(), 403);

        $period = $request->string('period')->toString() ?: 'month';
        $from = $request->filled('from') ? Carbon::parse($request->string('from')->toString()) : null;
        $to = $request->filled('to') ? Carbon::parse($request->string('to')->toString()) : null;

        $data = $insights->forShop($company, $period, $from, $to);
        $hasGrowth = $entitlements->hasGrowth($company);

        return view('insights.index', [
            'shop' => $company,
            'period' => $period,
            'insights' => $data,
            'showBranches' => $company->branches()->count() > 1,
            'hasGrowth' => $hasGrowth,
            'savedPresets' => $hasGrowth
                ? ShopReportPreset::query()
                    ->where('user_id', $request->user()->id)
                    ->where('report_key', 'insights')
                    ->latest()
                    ->get()
                : collect(),
        ]);
    }

    public function weekly(Request $request, ShopInsightsService $insights): View
    {
        $company = $request->user()?->company;
        abort_unless($company !== null, 403);
        abort_unless($request->user()?->isShopOwner(), 403);

        $data = $insights->forShop($company, 'week');

        return view('insights.weekly', [
            'shop' => $company,
            'insights' => $data,
        ]);
    }
}
