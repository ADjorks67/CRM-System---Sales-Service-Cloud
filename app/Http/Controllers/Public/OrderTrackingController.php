<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderFile;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\Orders\DepositGateService;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    public function show(string $shop, string $token, DepositGateService $deposits): View
    {
        $company = Company::query()
            ->where('slug', $shop)
            ->firstOrFail();

        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->with(['customer', 'branch', 'proofs'])
            ->firstOrFail();

        $visibleFiles = OrderFile::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('print_order_id', $order->id)
            ->whereIn('visibility', ['customer_upload', 'shared_with_customer'])
            ->orderBy('created_at')
            ->get();

        $jobType = app(JobTypeCatalog::class)->findForTenant((int) $company->id, (string) $order->job_type);

        return view('public.orders.track', [
            'shop' => $company,
            'order' => $order,
            'jobType' => $jobType,
            'specRows' => $order->specDisplayRows(null, $jobType),
            'depositRequired' => $deposits->depositRequiredAmount($order, $company),
            'customerFiles' => $visibleFiles->where('visibility', 'customer_upload')->values(),
            'sharedFiles' => $visibleFiles->where('visibility', 'shared_with_customer')->values(),
        ]);
    }
}
