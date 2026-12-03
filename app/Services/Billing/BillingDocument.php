<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Quotation;
use App\Services\Payments\OrderPaymentCalculator;
use App\Services\Receipts\ReceiptDocument;
use App\Services\Receipts\ReceiptLogoService;
use App\Services\Receipts\UserSignatureStore;
use App\Support\BrandColour;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Renders Growth quotations and invoices as real A4 documents. One Blade
 * template is shared by the on-screen/print view and the DomPDF render,
 * mirroring the receipt stack: fixed light palette, brand-colour accent,
 * logo/initials header, inline-SVG QR for HTML and PNG data URI for PDF.
 */
class BillingDocument
{
    public function __construct(
        private readonly ReceiptDocument $receiptDocument,
        private readonly ReceiptLogoService $logos,
        private readonly UserSignatureStore $signatures,
        private readonly OrderPaymentCalculator $payments,
    ) {}

    /**
     * Data shared by the HTML view and the PDF render.
     *
     * @return array<string, mixed>
     */
    public function data(Quotation|Invoice $doc, bool $pdf = false, ?string $publicUrlOverride = null): array
    {
        $relations = ['customer', 'printOrder.customer', 'printOrder.branch', 'tenant', 'issuedBy.role'];
        if ($doc instanceof Invoice) {
            $relations[] = 'quotation';
        }
        $doc->loadMissing($relations);

        $type = $doc instanceof Invoice ? 'invoice' : 'quotation';
        $shop = $doc->tenant;
        $order = $doc->printOrder;
        $branch = $order?->branch ?? $shop?->primaryBranch();

        $lineItems = $this->lineItems($doc);
        $subtotal = array_sum(array_map(
            fn (array $item): float => $item['amount'],
            $lineItems,
        ));
        $discount = max(0.0, (float) ($doc->discount ?? 0));
        $total = (float) $doc->total;

        $paid = 0.0;
        if ($doc instanceof Invoice && $order !== null) {
            $paid = $this->payments->paidTotal($order);
        }

        $publicUrl = $publicUrlOverride ?? $this->publicUrl($doc, $type);
        $issuedAt = $doc instanceof Invoice
            ? ($doc->issued_at ?? $doc->created_at)
            : ($doc->sent_at ?? $doc->created_at);

        return [
            'doc' => $doc,
            'type' => $type,
            'isInvoice' => $doc instanceof Invoice,
            'shop' => $shop,
            'branch' => $branch,
            'customer' => $doc->customer,
            'order' => $order,
            'lineItems' => $lineItems,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'paid' => $paid,
            'balanceDue' => max(0.0, $total - $paid),
            'issuedAt' => $issuedAt,
            'dueLabel' => $doc instanceof Invoice ? 'Due' : 'Valid until',
            'dueAt' => $doc instanceof Invoice ? $doc->due_at : $doc->valid_until,
            'statusLabel' => $this->statusLabel($doc),
            'brandColor' => BrandColour::normalize($shop?->settings['receipt_brand_color'] ?? null),
            'logoDataUri' => $shop ? $this->logos->dataUri($shop) : null,
            'logoSize' => $shop ? $this->logos->displaySize($shop) : null,
            'watermarkDataUri' => $shop ? $this->logos->watermarkDataUri($shop) : null,
            'qrSvg' => $this->receiptDocument->qrSvg($publicUrl === '#' ? 'about:blank' : $publicUrl),
            'qrDataUri' => $this->receiptDocument->qrDataUri($publicUrl === '#' ? 'about:blank' : $publicUrl),
            'publicUrl' => $publicUrl,
            'signatureDataUri' => $this->signatures->dataUriForPath($doc->signature_path),
            'signerName' => $this->displayName($doc->issuedBy?->name),
            'signerRole' => $doc->issuedBy?->role?->name,
            'paymentMethods' => $this->paymentMethods($shop),
            'customerName' => $this->displayName($doc->customer?->name ?? 'Customer'),
            'pdf' => $pdf,
        ];
    }

    public function view(Quotation|Invoice $doc, bool $pdf = false, ?string $publicUrlOverride = null): View
    {
        return view('billing.document', $this->data($doc, $pdf, $publicUrlOverride));
    }

    public function pdf(Quotation|Invoice $doc, ?string $publicUrlOverride = null): string
    {
        $this->registerFonts();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'Instrument Sans');

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('a4');
        $dompdf->loadHtml($this->view($doc, pdf: true, publicUrlOverride: $publicUrlOverride)->render());
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $pageCount = $canvas->get_page_count();
        $font = $dompdf->getFontMetrics()->getFont('Helvetica', 'normal');
        for ($page = 1; $page <= $pageCount; $page++) {
            $canvas->page_text(510, 830, 'Page '.$page.' of '.$pageCount, $font, 8, [0.36, 0.39, 0.44]);
        }

        return $dompdf->output();
    }

    /**
     * Documents created before public links existed get a token on first
     * view so the public page and QR always resolve.
     */
    public function ensurePublicToken(Quotation|Invoice $doc): void
    {
        if ($doc->public_token !== null && $doc->public_token !== '') {
            return;
        }

        $doc->forceFill(['public_token' => Str::random(48)])->save();
    }

    public function publicUrl(Quotation|Invoice $doc, ?string $type = null): string
    {
        $type ??= $doc instanceof Invoice ? 'invoice' : 'quotation';
        $shop = $doc->tenant?->slug ?? 'shop';
        $token = $doc->public_token;

        if ($token === null || $token === '') {
            return '#';
        }

        return $type === 'invoice'
            ? route('public.orders.billing.invoice', ['shop' => $shop, 'token' => $token])
            : route('public.orders.billing.quotation', ['shop' => $shop, 'token' => $token]);
    }

    /**
     * Normalized line items: description, qty, unit_price, amount.
     *
     * @return list<array{description: string, qty: float, unit_price: float, amount: float}>
     */
    private function lineItems(Quotation|Invoice $doc): array
    {
        $items = [];

        foreach ((array) ($doc->line_items ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $description = trim((string) ($item['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            $qty = (float) ($item['qty'] ?? 1);
            $unitPrice = (float) ($item['unit_price'] ?? 0);

            $items[] = [
                'description' => $description,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'amount' => round($qty * $unitPrice, 2),
            ];
        }

        if ($items === [] && (float) $doc->total > 0) {
            $items[] = [
                'description' => 'Services',
                'qty' => 1.0,
                'unit_price' => (float) $doc->total,
                'amount' => (float) $doc->total,
            ];
        }

        return $items;
    }

    private function statusLabel(Quotation|Invoice $doc): string
    {
        return match ((string) $doc->status) {
            'draft' => 'Draft',
            'sent' => 'Sent',
            'accepted' => 'Accepted',
            'declined' => 'Declined',
            'issued' => 'Issued',
            'paid' => 'Paid',
            'void' => 'Void',
            default => ucfirst((string) $doc->status),
        };
    }

    /**
     * Payment methods offered on the invoice "How to pay" box. Falls back
     * to the Starter-style cash + Mobile Money pair when the shop has not
     * configured anything.
     *
     * @return array{cash: bool, mobile_money: bool, bank_transfer: bool, paystack_link: bool}
     */
    private function paymentMethods($shop): array
    {
        $settings = $shop?->settings ?? [];
        $methods = $settings['payment_methods'] ?? [];

        if (! is_array($methods) || $methods === []) {
            $methods = ['cash' => true, 'mobile_money' => true];
        }

        return [
            'cash' => (bool) ($methods['cash'] ?? true),
            'mobile_money' => (bool) ($methods['mobile_money'] ?? true),
            'bank_transfer' => (bool) ($methods['bank_transfer'] ?? false),
            'paystack_link' => (bool) ($methods['paystack_link'] ?? false),
        ];
    }

    private function displayName(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '';
        }

        return Str::title(Str::lower($name));
    }

    private function registerFonts(): void
    {
        $files = [
            ['Bricolage Grotesque', 'regular', resource_path('fonts/bricolage/bricolage-grotesque-v9-latin-regular.ttf')],
            ['Bricolage Grotesque', 'bold', resource_path('fonts/bricolage/bricolage-grotesque-v9-latin-700.ttf')],
            ['Bricolage Grotesque', '700', resource_path('fonts/bricolage/bricolage-grotesque-v9-latin-700.ttf')],
            ['Bricolage Grotesque', '600', resource_path('fonts/bricolage/bricolage-grotesque-v9-latin-600.ttf')],
            ['Instrument Sans', 'regular', resource_path('fonts/instrument/instrument-sans-v4-latin-regular.ttf')],
            ['Instrument Sans', '500', resource_path('fonts/instrument/instrument-sans-v4-latin-500.ttf')],
            ['Instrument Sans', '600', resource_path('fonts/instrument/instrument-sans-v4-latin-600.ttf')],
            ['Instrument Sans', 'bold', resource_path('fonts/instrument/instrument-sans-v4-latin-700.ttf')],
            ['Instrument Sans', '700', resource_path('fonts/instrument/instrument-sans-v4-latin-700.ttf')],
        ];

        foreach ($files as [$family, $style, $path]) {
            if (! is_file($path)) {
                continue;
            }
            try {
                FontMetrics::registerFont([
                    'family' => $family,
                    'style' => $style === 'regular' ? '' : $style,
                    'weight' => $style === 'regular' ? 'normal' : $style,
                    'src' => $path,
                ]);
            } catch (\Throwable) {
                // Missing glyph coverage falls back to the default font.
            }
        }
    }
}
