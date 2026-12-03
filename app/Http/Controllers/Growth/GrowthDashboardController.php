<?php

namespace App\Http\Controllers\Growth;

use App\Enums\PaymentRecordingStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\OrderPayment;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Growth\GrowthDashboardService;
use App\Services\Insights\ShopInsightsService;
use App\Support\CsvFormula;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class GrowthDashboardController extends Controller
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly GrowthDashboardService $dashboards,
        private readonly ActiveBranch $activeBranch,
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
        abort_if($request->user()->hasRole(RoleSlug::BranchManager) && $request->user()->branch_id === null, 403);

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

    public function cashierPayments(Request $request, ShopInsightsService $insights): View
    {
        $user = $request->user();
        $company = $user->company;
        $this->entitlements->assertGrowth($company);
        abort_unless($user->hasRole(RoleSlug::Cashier) || $user->isShopOwner(), 403);

        $branchId = null;
        if ($user->hasRole(RoleSlug::Cashier) && ! $user->isShopOwner()) {
            abort_if($user->branch_id === null, 403);
            $branchId = (int) $user->branch_id;
        } elseif ($user->isShopOwner()) {
            $branchId = $this->activeBranch->idFor($user);
        }

        $summary = $insights->forShop($company, 'week', null, null, $branchId);
        $mine = OrderPayment::query()
            ->where('recorded_by_user_id', $user->id)
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ])
            ->whereBetween('paid_at', [$summary['from'], $summary['to']])
            ->get();

        return view('growth.cashier-payments', [
            'mineTotal' => (float) $mine->sum('amount'),
            'mineCount' => $mine->count(),
            'branchCollected' => $summary['money_collected'],
            'outstanding' => $summary['outstanding'],
            'period' => $summary['period_label'],
        ]);
    }

    public function exportOrders(Request $request): Response
    {
        $user = $request->user();
        $this->entitlements->assertGrowth($user->company);
        abort_unless(
            $user->isShopOwner()
                || ($user->hasRole(RoleSlug::BranchManager) && $user->branch_id !== null),
            403
        );

        $ordersQuery = PrintOrder::query()->with('customer')->latest()->limit(500);
        $this->activeBranch->applyToOrders($ordersQuery, $this->exportBranchId($user), (int) $user->company_id);

        $csv = $this->dashboards->ordersToCsv($ordersQuery->get());

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="orders-export.csv"',
        ]);
    }

    public function exportProofs(Request $request): Response
    {
        $user = $request->user();
        $this->entitlements->assertGrowth($user->company);
        abort_unless(
            $user->isShopOwner()
                || ($user->hasRole(RoleSlug::BranchManager) && $user->branch_id !== null),
            403
        );

        $proofsQuery = OrderProof::query()
            ->with('printOrder')
            ->whereHas('printOrder', function ($q) use ($user): void {
                $this->activeBranch->applyToOrders($q, $this->exportBranchId($user), (int) $user->company_id);
            })
            ->latest()
            ->limit(500);

        $proofs = $proofsQuery->get();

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
            ->map(fn (array $row) => collect($row)->map(fn ($v) => '"'.str_replace('"', '""', CsvFormula::cell($v)).'"')->implode(','))
            ->implode("\n");

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="proof-approvals.csv"',
        ]);
    }

    private function exportBranchId(User $user): ?int
    {
        if ($user->hasRole(RoleSlug::BranchManager) && ! $user->isShopOwner()) {
            return $user->branch_id !== null ? (int) $user->branch_id : null;
        }

        return $user->isShopOwner() ? $this->activeBranch->idFor($user) : null;
    }
}
