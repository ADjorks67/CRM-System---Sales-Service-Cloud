<?php

namespace App\Http\Controllers\Growth;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use App\Services\Growth\GrowthDashboardService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class GrowthDashboardController extends Controller
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly GrowthDashboardService $dashboards,
    ) {}

    public function owner(Request $request): View
    {
        $company = $request->user()->company;
        $this->entitlements->assertGrowth($company);
        abort_unless($request->user()->isShopOwner(), 403);

        return view('growth.owner', [
            'data' => $this->dashboards->forOwner($company),
        ]);
    }

    public function branch(Request $request): View
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless(
            $request->user()->hasRole(RoleSlug::BranchManager) || $request->user()->isShopOwner(),
            403
        );

        return view('growth.branch', [
            'data' => $this->dashboards->forBranchManager($request->user()),
        ]);
    }

    public function design(Request $request): View
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless(
            $request->user()->hasRole(RoleSlug::Designer) || $request->user()->isShopOwner(),
            403
        );

        return view('growth.design', [
            'data' => $this->dashboards->forDesigner($request->user()),
        ]);
    }

    public function production(Request $request): View
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless(
            $request->user()->hasRole(RoleSlug::Production) || $request->user()->isShopOwner(),
            403
        );

        return view('growth.production', [
            'data' => $this->dashboards->forProduction($request->user()),
        ]);
    }

    public function cashier(Request $request): View
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless(
            $request->user()->hasRole(RoleSlug::Cashier) || $request->user()->isShopOwner(),
            403
        );

        return view('growth.cashier', [
            'data' => $this->dashboards->forCashier($request->user()),
        ]);
    }

    public function exportOrders(Request $request): Response
    {
        $this->entitlements->assertGrowth($request->user()->company);

        $orders = PrintOrder::query()->with('customer')->latest()->limit(500)->get();
        $csv = $this->dashboards->ordersToCsv($orders);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="orders-export.csv"',
        ]);
    }

    public function exportProofs(Request $request): Response
    {
        $this->entitlements->assertGrowth($request->user()->company);

        $proofs = OrderProof::query()
            ->with('printOrder')
            ->latest()
            ->limit(500)
            ->get();

        $rows = [['Order', 'Version', 'Status', 'File', 'Responded at']];
        foreach ($proofs as $proof) {
            $rows[] = [
                $proof->printOrder?->reference,
                $proof->version,
                $proof->status,
                $proof->original_name,
                optional($proof->responded_at)->toDateTimeString(),
            ];
        }

        $csv = collect($rows)
            ->map(fn (array $row) => collect($row)->map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"')->implode(','))
            ->implode("\n");

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="proof-approvals.csv"',
        ]);
    }
}
