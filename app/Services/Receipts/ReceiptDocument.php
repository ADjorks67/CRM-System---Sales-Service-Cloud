<?php

namespace App\Services\Receipts;

use App\Models\OrderReceipt;
use App\Models\PrintOrder;
use App\Support\BrandColour;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Renders the official receipt: one Blade document shared by the
 * on-screen/print view and the DomPDF download. Fixed brand colours,
 * Bricolage Grotesque headings and Instrument Sans body text; the
 * only shop-customisable colour is the brand accent.
 */
class ReceiptDocument
{
    public const INK = '#1D2420';

    public const MUTED = '#5B6470';

    public const RULE = '#E2E6EA';

    public const TINT = '#F4F6F8';

    public const DANGER = '#B3261E';

    public function __construct(
        private readonly OrderReceiptService $receipts,
        private readonly ReceiptLogoService $logos,
        private readonly UserSignatureStore $signatures,
    ) {}

    /**
     * Data shared by the HTML view and the PDF render.
     *
     * @return array<string, mixed>
     */
    public function data(PrintOrder $order, OrderReceipt $receipt, string $trackingUrl, bool $pdf = false): array
    {
        $order->loadMissing(['customer', 'branch', 'tenant', 'assignedTo']);
        $receipt->loadMissing(['issuedBy', 'voidedBy', 'supersedes', 'signedBy']);

        $payments = $this->receipts->countedPayments($order);
        $quoted = (float) ($order->quoted_amount ?? 0);
        $running = 0.0;
        $timeline = $payments->map(function ($payment) use (&$running, $quoted): array {
            $running += (float) $payment->amount;
            $left = max(0.0, $quoted - $running);

            return [
                'payment' => $payment,
                'balance_after' => $left,
                'is_last' => false,
            ];
        })->values();
        if ($timeline->isNotEmpty()) {
            $timeline->last()['is_last'] = true;
        }

        $overpaid = max(0.0, $running - $quoted);
        $shop = $order->tenant;

        return [
            'receipt' => $receipt,
            'order' => $order,
            'shop' => $shop,
            'branch' => $order->branch,
            'customer' => $order->customer,
            'timeline' => $timeline,
            'totalPaid' => $running,
            'quotedTotal' => $quoted,
            'balanceDue' => max(0.0, $quoted - $running),
            'overpaid' => $overpaid,
            'trackingUrl' => $trackingUrl,
            'brandColor' => BrandColour::normalize($shop?->settings['receipt_brand_color'] ?? null),
            'logoDataUri' => $shop ? $this->logos->dataUri($shop) : null,
            'logoSize' => $shop ? $this->logos->displaySize($shop) : null,
            'watermarkDataUri' => $shop ? $this->logos->watermarkDataUri($shop) : null,
            'qrSvg' => $this->qrSvg($trackingUrl),
            'qrDataUri' => $this->qrDataUri($trackingUrl),
            'voidMarkDataUri' => $receipt->isVoided() ? $this->voidMarkDataUri() : null,
            'signatureDataUri' => $this->signatures->receiptDataUri($receipt),
            'signerName' => $this->displayName($receipt->signedBy?->name ?? $receipt->issuedBy?->name),
            'servedByName' => $this->displayName($order->assignedTo?->name ?? $order->branch?->name),
            'customerName' => $this->displayName($order->customer?->name ?? 'Customer'),
            'pdf' => $pdf,
        ];
    }

    public function view(PrintOrder $order, OrderReceipt $receipt, string $trackingUrl, bool $pdf = false): View
    {
        return view('receipts.document', $this->data($order, $receipt, $trackingUrl, $pdf));
    }

    public function pdf(PrintOrder $order, OrderReceipt $receipt, string $trackingUrl): string
    {
        $this->registerFonts();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'Instrument Sans');

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('a4');
        $dompdf->loadHtml($this->view($order, $receipt, $trackingUrl, pdf: true)->render());
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Inline SVG QR code for the HTML receipt. Dompdf cannot render
     * inline SVG, so the PDF path uses the PNG data URI instead.
     */
    public function qrSvg(string $url): string
    {
        $options = new QROptions;
        $options->outputInterface = QRMarkupSVG::class;
        $options->outputBase64 = false;
        $options->svgAddXmlHeader = false;
        $options->eccLevel = EccLevel::M;

        return (string) (new QRCode($options))->render($url);
    }

    /**
     * PNG QR code (GD renderer) as a data URI for the DomPDF render,
     * which has no SVG support.
     */
    public function qrDataUri(string $url): string
    {
        $options = new QROptions;
        $options->outputInterface = QRGdImagePNG::class;
        $options->scale = 6;
        $options->eccLevel = EccLevel::M;

        $png = (new QRCode($options))->render($url);

        return 'data:image/png;base64,'.base64_encode((string) $png);
    }

    /**
     * Diagonal VOID mark rendered once with GD (rotation survives the
     * PDF pipeline, unlike CSS transforms) as a transparent PNG.
     */
    public function voidMarkDataUri(): string
    {
        $w = 900;
        $h = 300;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefilledrectangle($img, 0, 0, $w, $h, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        [$r, $g, $b] = [0xB3, 0x26, 0x1E];
        $color = (int) imagecolorallocatealpha($img, $r, $g, $b, 88); // ~30% opacity

        $font = $this->fontPath('bricolage-bold');
        if ($font !== null) {
            $size = 150;
            $bbox = imagettfbbox($size, -14, $font, 'VOID');
            $tw = $bbox[2] - $bbox[0];
            $th = $bbox[1] - $bbox[7];
            imagettftext($img, $size, -14, (int) (($w - $tw) / 2) - $bbox[0], (int) (($h + $th) / 2), $color, $font, 'VOID');
        } else {
            imagestring($img, 5, (int) ($w / 2) - 60, (int) ($h / 2) - 10, 'VOID', $color);
        }

        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * Title-case a display name (never mutates stored data).
     */
    private function displayName(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '';
        }

        return Str::title(Str::lower($name));
    }

    /**
     * Registers the bundled Bricolage Grotesque and Instrument Sans
     * faces with Dompdf so headings and body text use the document
     * fonts. Falls back silently to the default sans if a file is
     * missing.
     */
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

    private function fontPath(string $weight): ?string
    {
        $map = [
            'bricolage-bold' => resource_path('fonts/bricolage/bricolage-grotesque-v9-latin-700.ttf'),
        ];
        $path = $map[$weight] ?? null;

        return $path !== null && is_file($path) ? $path : null;
    }
}
