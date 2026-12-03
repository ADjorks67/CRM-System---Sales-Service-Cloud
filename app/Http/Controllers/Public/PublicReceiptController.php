<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderReceipt;
use App\Models\PrintOrder;
use App\Services\Receipts\OrderReceiptService;
use App\Services\Receipts\ReceiptDocument;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicReceiptController extends Controller
{
    public function show(
        string $shop,
        string $token,
        OrderReceiptService $receipts,
        ReceiptDocument $document,
    ): SymfonyResponse {
        [$company, $order, $receipt] = $this->resolve($shop, $token, $receipts);

        return response()
            ->view('public.orders.receipt', [
                'shop' => $company,
                'order' => $order,
                'receipt' => $receipt,
                'documentHtml' => $document->view($order, $receipt, $this->trackingUrl($company, $order))->render(),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function pdf(
        string $shop,
        string $token,
        OrderReceiptService $receipts,
        ReceiptDocument $document,
    ): SymfonyResponse {
        [$company, $order, $receipt] = $this->resolve($shop, $token, $receipts);

        return response($document->pdf($order, $receipt, $this->trackingUrl($company, $order)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="receipt-'.$receipt->receipt_number.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * @return array{0: Company, 1: PrintOrder, 2: OrderReceipt}
     */
    private function resolve(string $shop, string $token, OrderReceiptService $receipts): array
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->with(['customer', 'branch'])
            ->firstOrFail();

        $receipt = $receipts->latestFor($order);
        abort_if($receipt === null, 404);

        return [$company, $order, $receipt];
    }

    private function trackingUrl(Company $company, PrintOrder $order): string
    {
        return route('public.orders.track', [
            'shop' => $company->slug,
            'token' => $order->tracking_token,
        ]);
    }
}
