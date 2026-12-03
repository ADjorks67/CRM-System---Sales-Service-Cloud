<?php

namespace App\Http\Controllers\Receipts;

use App\Http\Controllers\Controller;
use App\Models\PrintOrder;
use App\Services\Receipts\OrderReceiptService;
use App\Services\Receipts\ReceiptDocument;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class OrderReceiptController extends Controller
{
    public function show(
        PrintOrder $order,
        OrderReceiptService $receipts,
        ReceiptDocument $document,
    ): SymfonyResponse {
        $this->authorize('managePayments', $order);

        $receipt = $receipts->latestFor($order);
        abort_if($receipt === null, 404);

        return response()
            ->view('receipts.show', [
                'order' => $order,
                'receipt' => $receipt,
                'documentHtml' => $document->view($order, $receipt, $this->trackingUrl($order))->render(),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function pdf(
        PrintOrder $order,
        OrderReceiptService $receipts,
        ReceiptDocument $document,
    ): SymfonyResponse {
        $this->authorize('managePayments', $order);

        $receipt = $receipts->latestFor($order);
        abort_if($receipt === null, 404);

        return response($document->pdf($order, $receipt, $this->trackingUrl($order)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="receipt-'.$receipt->receipt_number.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function trackingUrl(PrintOrder $order): string
    {
        return route('public.orders.track', [
            'shop' => $order->tenant?->slug ?? 'shop',
            'token' => $order->tracking_token,
        ]);
    }
}
