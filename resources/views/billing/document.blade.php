@php
    $shopName = $shop?->name ?? 'Shop';
    $branchName = $branch?->name;
    $shopPhone = $branch?->phone ?: $shop?->phone;
    $money = fn ($v) => 'GH₵ '.number_format((float) $v, 2);
    $docTitle = $isInvoice ? 'Invoice' : 'Quotation';
    $docNumber = $doc->reference;
    $shopInitials = collect(preg_split('/\s+/', trim($shopName)) ?: [])
        ->take(2)
        ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
        ->implode('');
    $settings = $shop?->settings ?? [];
    $methods = $paymentMethods;
    $hasPaymentDetails = ($methods['mobile_money'] && filled($settings['momo_number'] ?? null))
        || ($methods['bank_transfer'] && filled($settings['bank_details'] ?? null))
        || ($methods['paystack_link'] && filled($settings['paystack_payment_link'] ?? null))
        || $methods['cash'];
@endphp
<style>
@import url('https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;600;700;800&family=Instrument+Sans:wght@400;500;600;700&display=swap');
.bd-sheet{position:relative;width:100%;max-width:760px;margin:0 auto;background:#ffffff;color:#1D2420;font-family:'Instrument Sans','Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.45;border-radius:12px;overflow:hidden;box-shadow:0 10px 40px rgba(22,24,26,.10)}
.bd-topbar{height:10px;width:100%}
.bd-watermark{position:absolute;top:30%;left:50%;width:520px;max-width:90%;height:auto;margin-left:-260px;pointer-events:none;z-index:0;opacity:.5}
.bd-head{position:relative;z-index:1;padding:22px 28px 6px}
.bd-head td{vertical-align:middle}
.bd-logoimg{display:block;max-height:44px;max-width:140px;width:auto;height:auto}
.bd-logo{width:44px;height:44px;border-radius:10px;background:{{ $brandColor }};color:#fff;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:18px;text-align:center;line-height:44px}
.bd-shopname{font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:20px;color:#1D2420;letter-spacing:-.01em}
.bd-shopmeta{font-size:12px;color:#5B6470;margin-top:2px}
.bd-headright{text-align:right;white-space:nowrap}
.bd-headkicker{font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#5B6470}
.bd-headnum{font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:18px;color:#1D2420;margin-top:1px}
.bd-headdate{font-size:12px;color:#5B6470;margin-top:2px}
.bd-meta{position:relative;z-index:1;display:table;width:100%;margin-top:14px}
.bd-meta td{vertical-align:top;padding:0 28px}
.bd-card{border:1px solid #E2E6EA;border-radius:10px;padding:12px 14px;background:#F4F6F8}
.bd-card h3{font-family:'Bricolage Grotesque',sans-serif;font-weight:600;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#5B6470;margin:0 0 6px}
.bd-card p{margin:1px 0;font-size:13px}
.bd-card .bd-muted{color:#5B6470;font-size:12px}
.bd-pill{display:inline-block;border:1.5px solid {{ $brandColor }};color:{{ $brandColor }};border-radius:999px;padding:4px 14px;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:12px;letter-spacing:.04em;margin-top:8px}
.bd-lines{position:relative;z-index:1;margin:18px 28px 0;border:1px solid #E2E6EA;border-radius:10px;border-collapse:separate;border-spacing:0;overflow:hidden}
.bd-lines th{background:#F4F6F8;font-family:'Bricolage Grotesque',sans-serif;font-weight:600;font-size:12px;letter-spacing:.05em;text-transform:uppercase;color:#5B6470;text-align:left;padding:9px 12px;border-bottom:1px solid #E2E6EA}
.bd-lines td{padding:9px 12px;border-bottom:1px solid #EEF1F3;font-size:13px;vertical-align:top}
.bd-lines tr:last-child td{border-bottom:none}
.bd-lines .bd-num{text-align:right;white-space:nowrap;font-family:'Bricolage Grotesque',sans-serif;font-weight:600}
.bd-totals{position:relative;z-index:1;display:table;margin:14px 28px 0 0;float:right;border-collapse:collapse}
.bd-totals td{padding:4px 0;font-size:13px}
.bd-totals .bd-l{display:table-cell;text-align:right;color:#5B6470;padding-right:16px}
.bd-totals .bd-v{display:table-cell;min-width:120px;text-align:right;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:14px;color:#1D2420;white-space:nowrap}
.bd-totals tr.bd-grand .bd-l,.bd-totals tr.bd-grand .bd-v{font-size:16px;border-top:1.5px solid #E2E6EA;padding-top:8px}
.bd-totals tr.bd-due .bd-l,.bd-totals tr.bd-due .bd-v{font-size:20px;color:{{ $brandColor }}}
.bd-clear{clear:both}
.bd-pay{position:relative;z-index:1;margin:18px 28px 0;border:1px solid #E2E6EA;border-radius:10px;padding:14px 16px;background:#F4F6F8}
.bd-pay h3{font-family:'Bricolage Grotesque',sans-serif;font-weight:600;font-size:14px;color:#1D2420;margin:0 0 8px}
.bd-pay p{margin:2px 0;font-size:13px}
.bd-pay .bd-muted{color:#5B6470;font-size:12px}
.bd-notes{position:relative;z-index:1;margin:18px 28px 0;font-size:13px;color:#1D2420}
.bd-notes h3{font-family:'Bricolage Grotesque',sans-serif;font-weight:600;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#5B6470;margin:0 0 6px}
.bd-foot{position:relative;z-index:1;border-top:1px solid #E2E6EA;margin-top:22px;padding:16px 28px 20px;display:table;width:100%}
.bd-foot td{vertical-align:bottom}
.bd-sig{text-align:center;min-width:200px}
.bd-sig .bd-sigimg{display:block;max-width:220px;max-height:72px;width:auto;height:auto;margin:0 auto}
.bd-sig .bd-signame{font-family:'Bricolage Grotesque',sans-serif;font-style:italic;font-weight:600;font-size:18px;color:#1D2420;border-bottom:1px solid #1D2420;display:inline-block;min-width:140px;padding:0 8px 2px}
.bd-sig .bd-sigcap{font-size:12px;color:#5B6470;margin-top:4px}
.bd-qr{text-align:right}
.bd-qr svg{width:84px;height:84px}
.bd-qr img{width:84px;height:84px}
.bd-qr .bd-qrurl{font-size:12px;color:#5B6470;word-break:break-all;max-width:200px;display:inline-block;margin-top:4px}
.bd-powered{font-size:12px;color:#5B6470;margin-top:6px}
@media print{.bd-sheet{box-shadow:none;max-width:none;border-radius:0}}
</style>

<div class="bd-sheet">
    <div class="bd-topbar" style="background:{{ $brandColor }}"></div>

    @if ($watermarkDataUri)
        <img class="bd-watermark" src="{{ $watermarkDataUri }}" alt="">
    @endif

    <table class="bd-head" cellpadding="0" cellspacing="0"><tr>
        <td style="width:56px">
            @if ($logoDataUri)
                <img class="bd-logoimg" src="{{ $logoDataUri }}" alt="{{ $shopName }} logo"@if ($logoSize) width="{{ $logoSize[0] }}" height="{{ $logoSize[1] }}"@endif>
            @else
                <div class="bd-logo">{{ $shopInitials !== '' ? $shopInitials : 'S' }}</div>
            @endif
        </td>
        <td>
            <div class="bd-shopname">{{ $shopName }}</div>
            <div class="bd-shopmeta">
                @if ($branchName){{ $branchName }}@endif
                @if ($branchName && $shopPhone) · @endif
                @if ($shopPhone){{ $shopPhone }}@endif
            </div>
        </td>
        <td class="bd-headright">
            <div class="bd-headkicker">{{ $docTitle }}</div>
            <div class="bd-headnum">{{ $docNumber }}</div>
            <div class="bd-headdate">{{ $issuedAt?->format('j F Y') }}</div>
        </td>
    </tr></table>

    <table class="bd-meta" cellpadding="0" cellspacing="0"><tr>
        <td style="width:50%">
            <div class="bd-card">
                <h3>Billed to</h3>
                <p><strong>{{ $customerName }}</strong></p>
                @if ($customer?->phone)<p class="bd-muted">{{ $customer->phone }}</p>@endif
                @if ($customer?->email)<p class="bd-muted">{{ $customer->email }}</p>@endif
            </div>
        </td>
        <td style="width:50%">
            <div class="bd-card">
                <h3>{{ $isInvoice ? 'Invoice' : 'Quotation' }} details</h3>
                <p>Issued: <strong>{{ $issuedAt?->format('j M Y') ?? '—' }}</strong></p>
                <p>{{ $dueLabel }}: <strong>{{ $dueAt?->format('j M Y') ?? '—' }}</strong></p>
                @if ($order)<p class="bd-muted">Order {{ $order->reference }}</p>@endif
                <span class="bd-pill">{{ $statusLabel }}</span>
            </div>
        </td>
    </tr></table>

    <table class="bd-lines" cellpadding="0" cellspacing="0">
        <thead>
            <tr>
                <th>Description</th>
                <th class="bd-num" style="width:70px">Qty</th>
                <th class="bd-num" style="width:110px">Unit price</th>
                <th class="bd-num" style="width:110px">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lineItems as $item)
                <tr>
                    <td>{{ $item['description'] }}</td>
                    <td class="bd-num">{{ rtrim(rtrim(number_format($item['qty'], 2, '.', ''), '0'), '.') }}</td>
                    <td class="bd-num">{{ $money($item['unit_price']) }}</td>
                    <td class="bd-num">{{ $money($item['amount']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="bd-totals" cellpadding="0" cellspacing="0">
        <tr>
            <td class="bd-l">Subtotal</td>
            <td class="bd-v">{{ $money($subtotal) }}</td>
        </tr>
        @if ($discount > 0.004)
            <tr>
                <td class="bd-l">Discount</td>
                <td class="bd-v">− {{ $money($discount) }}</td>
            </tr>
        @endif
        @if ($isInvoice)
            <tr>
                <td class="bd-l">Paid</td>
                <td class="bd-v">{{ $money($paid) }}</td>
            </tr>
            <tr class="bd-due">
                <td class="bd-l">Balance due</td>
                <td class="bd-v">{{ $money($balanceDue) }}</td>
            </tr>
        @else
            <tr class="bd-grand">
                <td class="bd-l">Total</td>
                <td class="bd-v">{{ $money($total) }}</td>
            </tr>
        @endif
    </table>
    <div class="bd-clear"></div>

    @if ($isInvoice && $hasPaymentDetails)
        <div class="bd-pay">
            <h3>How to pay</h3>
            @if ($methods['mobile_money'] && filled($settings['momo_number'] ?? null))
                <p>Mobile money ({{ $settings['momo_network'] ?? 'MoMo' }}): <strong>{{ $settings['momo_number'] }}</strong>@if (filled($settings['momo_account_name'] ?? null)) — {{ $settings['momo_account_name'] }}@endif</p>
            @endif
            @if ($methods['bank_transfer'] && filled($settings['bank_details'] ?? null))
                <p>Bank transfer: {!! nl2br(e($settings['bank_details'])) !!}</p>
            @endif
            @if ($methods['paystack_link'] && filled($settings['paystack_payment_link'] ?? null))
                <p>Pay online: <a href="{{ $settings['paystack_payment_link'] }}" style="color:{{ $brandColor }}">{{ $settings['paystack_payment_label'] ?? 'Pay online' }}</a></p>
            @endif
            @if ($order)<p class="bd-muted">Reference: {{ $order->reference }}</p>@endif
            <p class="bd-muted">@if ($methods['cash'])Or pay cash at the shop. @endif Relata never takes or holds your money — payments go directly to {{ $shopName }}.</p>
        </div>
    @endif

    @if (filled($doc->notes))
        <div class="bd-notes">
            <h3>Notes &amp; terms</h3>
            <p style="white-space:pre-line">{{ $doc->notes }}</p>
        </div>
    @endif

    <table class="bd-foot" cellpadding="0" cellspacing="0"><tr>
        <td style="width:34%">
            <div>
                @if ($isInvoice)
                    <strong>Thank you for your business.</strong> Please keep this invoice for your records.
                @else
                    <strong>Thank you.</strong> This quotation is valid until {{ $dueAt?->format('j M Y') ?? 'the date shown above' }} — reply to accept or decline.
                @endif
            </div>
        </td>
        <td style="width:30%" class="bd-sig">
            @if ($signatureDataUri)
                <img class="bd-sigimg" src="{{ $signatureDataUri }}" alt="Signature">
                <div class="bd-sigcap">{{ $signerName }}@if ($signerRole) · {{ $signerRole }}@endif</div>
            @elseif ($signerName !== '')
                <span class="bd-signame">{{ $signerName }}</span>
                <div class="bd-sigcap">{{ $signerRole ?: 'Authorized signature' }}</div>
            @endif
            <div class="bd-sigcap">{{ $issuedAt?->format('j M Y') }}</div>
        </td>
        <td class="bd-qr">
            @if ($pdf)
                <img src="{{ $qrDataUri }}" alt="QR code to the public {{ strtolower($docTitle) }} page">
            @else
                {!! $qrSvg !!}
            @endif
            <div class="bd-qrurl">{{ $publicUrl }}</div>
            <div class="bd-powered">Powered by Relata</div>
        </td>
    </tr></table>
</div>
