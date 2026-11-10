<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\ShopReportPreset;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SavedReportController extends Controller
{
    public function store(Request $request, EntitlementService $entitlements): RedirectResponse
    {
        $entitlements->assertGrowth($request->user()->company);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report_key' => ['required', 'string', 'max:80'],
            'filters' => ['nullable', 'array'],
        ]);

        ShopReportPreset::query()->create([
            'tenant_id' => $request->user()->company_id,
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'report_key' => $data['report_key'],
            'filters' => $data['filters'] ?? [],
        ]);

        return back()->with('success', 'Report preset saved.');
    }

    public function destroy(Request $request, ShopReportPreset $shopReportPreset, EntitlementService $entitlements): RedirectResponse
    {
        $entitlements->assertGrowth($request->user()->company);
        abort_unless((int) $shopReportPreset->user_id === (int) $request->user()->id, 403);
        $shopReportPreset->delete();

        return back()->with('success', 'Report preset deleted.');
    }
}
