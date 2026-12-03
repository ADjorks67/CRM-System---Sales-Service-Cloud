<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderProof;
use App\Services\Entitlements\EntitlementService;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\Orders\DepositGateService;
use App\Services\Receipts\OrderReceiptService;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    public function show(string $shop, string $token, DepositGateService $deposits, OrderReceiptService $receipts, EntitlementService $entitlements): View
    {
        $company = Company::query()
            ->where('slug', $shop)
            ->firstOrFail();

        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->with(['customer', 'branch'])
            ->firstOrFail();

        // Proofs and their files are tenant-scoped models; the public page has
        // no tenant context, so load them explicitly for this order only.
        $proofs = OrderProof::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('print_order_id', $order->id)
            ->orderBy('version')
            ->get();
        $proofFiles = OrderFile::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->whereIn('order_proof_id', $proofs->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('order_proof_id');
        $proofs->each(fn (OrderProof $proof) => $proof->setRelation(
            'files',
            $proofFiles->get($proof->id, collect())->values(),
        ));
        $order->setRelation('proofs', $proofs);

        $visibleFiles = OrderFile::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('print_order_id', $order->id)
            ->whereIn('visibility', ['customer_upload', 'shared_with_customer'])
            ->whereNull('order_proof_id')
            ->orderBy('created_at')
            ->get();

        $jobType = app(JobTypeCatalog::class)->findForTenant((int) $company->id, (string) $order->job_type);

        $latestProof = $order->proofs->sortByDesc('version')->first();

        $paidInFull = $order->isFullyPaid();

        return view('public.orders.track', [
            'receiptPayments' => $receipts->countedPayments($order),
            'latestReceipt' => $receipts->latestFor($order),
            'paidInFull' => $paidInFull,
            'shop' => $company,
            'hasGrowth' => $entitlements->hasGrowth($company),
            'order' => $order,
            'jobType' => $jobType,
            'latestProof' => $latestProof,
            'specRows' => $order->specDisplayRows(null, $jobType),
            'depositRequired' => $deposits->depositRequiredAmount($order, $company),
            'customerFiles' => $visibleFiles->where('visibility', 'customer_upload')->values(),
            'sharedFiles' => $visibleFiles->where('visibility', 'shared_with_customer')->values(),
        ]);
    }
}
