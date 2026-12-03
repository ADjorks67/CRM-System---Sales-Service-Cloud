@php
    use App\Enums\PaymentMethod;
    $isVoid = $receipt->isVoided();
    $shopName = $shop?->name ?? 'Shop';
    $branchName = $branch?->name;
    $shopPhone = $branch?->phone ?: $shop?->phone;
    $issuedBy = $receipt->issuedBy?->name ?? 'the shop team';
    $voidBy = $receipt->voidedBy?->name;
    $methodLabels = [
        'cash' => 'Cash',
        'mobile_money' => 'Mobile Money',
        'bank_transfer' => 'Bank transfer',
        'other' => 'Other',
    ];
    $shopInitials = collect(preg_split('/\s+/', trim($shopName)) ?: [])
        ->take(2)
        ->map(fn ($w) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($w, 0, 1)))
        ->implode('');
    $money = fn ($v) => 'GH₵ '.number_format((float) $v, 2);
@endphp
<style>
@import url('https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;600;700;800&family=Instrument+Sans:wght@400;500;600;700&display=swap');
.rc-sheet{position:relative;width:100%;max-width:720px;margin:0 auto;background:#ffffff;color:#1D2420;font-family:'Instrument Sans','Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.45;border-radius:12px;overflow:hidden;box-shadow:0 10px 40px rgba(22,24,26,.10)}
.rc-topbar{height:10px;width:100%}
.rc-watermark{position:absolute;top:30%;left:50%;width:520px;max-width:90%;height:auto;margin-left:-260px;pointer-events:none;z-index:0}
.rc-voidmark{position:absolute;top:38%;left:0;right:0;text-align:center;font-family:'Bricolage Grotesque',sans-serif;font-weight:800;font-size:96px;letter-spacing:.1em;color:rgba(179,38,30,.16);white-space:nowrap;pointer-events:none;z-index:0;transform:rotate(-12deg)}
.rc-voidmark img{width:520px;max-width:86%;height:auto}
.rc-head{position:relative;z-index:1;padding:22px 28px 6px}
.rc-head td{vertical-align:middle}
.rc-logoimg{display:block;max-height:44px;max-width:140px;width:auto;height:auto}
.rc-logo{width:44px;height:44px;border-radius:10px;background:{{ $brandColor }};color:#fff;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:18px;text-align:center;line-height:44px}
.rc-shopname{font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:20px;color:#1D2420;letter-spacing:-.01em}
.rc-shopmeta{font-size:12px;color:#5B6470;margin-top:2px}
.rc-headright{text-align:right;white-space:nowrap}
.rc-headkicker{font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#5B6470}
.rc-headnum{font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:18px;color:#1D2420;margin-top:1px}
.rc-headdate{font-size:12px;color:#5B6470;margin-top:2px}
.rc-hero{position:relative;z-index:1;padding:16px 28px 4px}
.rc-amountlbl{font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#5B6470}
.rc-amount{font-family:'Bricolage Grotesque',sans-serif;font-weight:800;font-size:44px;line-height:1.1;color:#1D2420;letter-spacing:-.02em;margin-top:2px}
.rc-herorow{display:table;width:100%;margin-top:12px}
.rc-herorow td{vertical-align:middle}
.rc-pill{display:inline-block;border:1.5px solid {{ $isVoid ? '#B3261E' : $brandColor }};color:{{ $isVoid ? '#B3261E' : $brandColor }};border-radius:999px;padding:4px 14px;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:13px;letter-spacing:.04em}
.rc-herodate{font-size:12px;color:#5B6470}
.rc-voidnote{margin-top:8px;font-size:13px;color:#B3261E;font-weight:600}
.rc-cols{position:relative;z-index:1;display:table;width:100%;margin-top:18px;border-top:1px solid #E2E6EA;border-bottom:1px solid #E2E6EA}
.rc-col{display:table-cell;width:33.33%;padding:12px 14px 12px 0;vertical-align:top}
.rc-col + .rc-col{border-left:1px solid #E2E6EA;padding-left:14px}
.rc-col + .rc-col + .rc-col{padding-right:0}
.rc-col h3{font-family:'Bricolage Grotesque',sans-serif;font-weight:600;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#5B6470;margin:0 0 6px}
.rc-col p{margin:1px 0;font-size:13px}
.rc-col .rc-muted{color:#5B6470;font-size:12px}
.rc-pay{position:relative;z-index:1;padding:16px 28px 4px}
.rc-pay h3{font-family:'Bricolage Grotesque',sans-serif;font-weight:600;font-size:14px;color:#1D2420;margin:0 0 10px}
.rc-tl{list-style:none;margin:0;padding:0}
.rc-tl li{display:table;width:100%;padding:8px 0;border-bottom:1px solid #EEF1F3}
.rc-tl li:last-child{border-bottom:none}
.rc-tl .rc-c1{display:table-cell;width:32%;font-size:12px;color:#5B6470;vertical-align:top;padding-right:8px}
.rc-tl .rc-c2{display:table-cell;font-size:13px;vertical-align:top}
.rc-tl .rc-c2 .rc-ref{display:block;font-size:12px;color:#5B6470}
.rc-tl .rc-c3{display:table-cell;width:22%;text-align:right;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:14px;color:#1D2420;vertical-align:top;white-space:nowrap}
.rc-totals{display:table;width:100%;margin-top:12px}
.rc-totals td{padding:3px 0;font-size:13px}
.rc-totals .rc-l{display:table-cell;text-align:right;color:#5B6470;padding-right:14px}
.rc-totals .rc-v{display:table-cell;width:130px;text-align:right;font-family:'Bricolage Grotesque',sans-serif;font-weight:700;font-size:14px;color:#1D2420;white-space:nowrap}
.rc-totals tr.rc-grand .rc-l,.rc-totals tr.rc-grand .rc-v{font-size:15px;color:#1D2420;border-top:1.5px solid #E2E6EA;padding-top:8px}
.rc-over{margin-top:8px;font-size:12px;color:#8A5A3C}
.rc-foot{position:relative;z-index:1;border-top:1px solid #E2E6EA;margin-top:20px;padding:16px 28px 20px;display:table;width:100%}
.rc-foot td{vertical-align:bottom}
.rc-thanks{font-size:13px;color:#1D2420;max-width:280px}
.rc-thanks b{font-family:'Bricolage Grotesque',sans-serif}
.rc-sig{text-align:center;min-width:200px}
.rc-sig .rc-sigimg{display:block;max-width:220px;max-height:72px;width:auto;height:auto;margin:0 auto}
.rc-sig .rc-signame{font-family:'Bricolage Grotesque',sans-serif;font-style:italic;font-weight:600;font-size:20px;color:#1D2420;border-bottom:1px solid #1D2420;display:inline-block;min-width:140px;padding:0 8px 2px}
.rc-sig .rc-sigcap{font-size:12px;color:#5B6470;margin-top:4px}
.rc-qr{text-align:right}
.rc-qr svg{width:84px;height:84px}
.rc-qr img{width:84px;height:84px}
.rc-qr .rc-qrurl{font-size:12px;color:#5B6470;word-break:break-all;max-width:200px;display:inline-block;margin-top:4px}
.rc-powered{font-size:12px;color:#5B6470;margin-top:6px}
@media print{.rc-sheet{box-shadow:none;max-width:none;border-radius:0}}
</style>

<div class="rc-sheet">
    <div class="rc-topbar" style="background:{{ $brandColor }}"></div>

    @if ($watermarkDataUri)
        <img class="rc-watermark" src="{{ $watermarkDataUri }}" alt="">
    @endif

    @if ($isVoid)
        @if ($pdf)
            <div class="rc-voidmark"><img src="{{ $voidMarkDataUri }}" alt="Void"></div>
        @else
            <div class="rc-voidmark" aria-hidden="true">VOID</div>
        @endif
    @endif

    <table class="rc-head" cellpadding="0" cellspacing="0"><tr>
        <td style="width:56px">
            @if ($logoDataUri)
                <img class="rc-logoimg" src="{{ $logoDataUri }}" alt="{{ $shopName }} logo"@if ($logoSize) width="{{ $logoSize[0] }}" height="{{ $logoSize[1] }}"@endif>
            @else
                <div class="rc-logo">{{ $shopInitials !== '' ? $shopInitials : 'S' }}</div>
            @endif
        </td>
        <td>
            <div class="rc-shopname">{{ $shopName }}</div>
            <div class="rc-shopmeta">
                @if ($branchName){{ $branchName }}@endif
                @if ($branchName && $shopPhone) · @endif
                @if ($shopPhone){{ $shopPhone }}@endif
            </div>
        </td>
        <td class="rc-headright">
            <div class="rc-headkicker">Receipt</div>
            <div class="rc-headnum">{{ $receipt->receipt_number }}</div>
            <div class="rc-headdate">{{ $receipt->issued_at?->format('j F Y') }}</div>
        </td>
    </tr></table>

    <div class="rc-hero">
        <div class="rc-amountlbl">Amount paid</div>
        <div class="rc-amount">{{ $money($totalPaid) }}</div>
        <table class="rc-herorow" cellpadding="0" cellspacing="0"><tr>
            <td>
                <span class="rc-pill">{{ $isVoid ? 'Voided' : 'Paid in full' }}</span>
            </td>
            <td class="rc-herodate" style="text-align:right">
                {{ $receipt->issued_at?->format('j M Y, g:ia') }}
            </td>
        </tr></table>
        @if ($isVoid)
            <div class="rc-voidnote">
                Voided {{ $receipt->voided_at?->format('j M Y, g:ia') }}
                @if ($voidBy) by {{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($voidBy)) }}@endif
                @if ($receipt->void_reason) — {{ $receipt->void_reason }}@endif
            </div>
        @endif
    </div>

    <table class="rc-cols" cellpadding="0" cellspacing="0"><tr>
        <td class="rc-col">
            <h3>Received from</h3>
            <p><strong>{{ $customerName }}</strong></p>
            @if ($customer?->phone)<p class="rc-muted">{{ $customer->phone }}</p>@endif
        </td>
        <td class="rc-col">
            <h3>For</h3>
            <p><strong>{{ \App\Support\RelataLabels::label('job_type', (string) $order->job_type) }}</strong></p>
            <p class="rc-muted">Order {{ $order->reference }}@if ($order->quantity) · Qty {{ $order->quantity }}@endif</p>
        </td>
        <td class="rc-col">
            <h3>Served by</h3>
            <p><strong>{{ $servedByName ?: 'Shop team' }}</strong></p>
            @if ($branchName)<p class="rc-muted">{{ $branchName }}</p>@endif
        </td>
    </tr></table>

    <div class="rc-pay">
        <h3>Payment history</h3>
        <ul class="rc-tl">
            @foreach ($timeline as $row)
                @php $p = $row['payment']; @endphp
                <li>
                    <span class="rc-c1">{{ $p->paid_at?->format('j M Y') }}<br>{{ $p->paid_at?->format('g:ia') }}</span>
                    <span class="rc-c2">
                        {{ $methodLabels[$p->method?->value] ?? $p->method?->label() ?? 'Payment' }}
                        <span class="rc-ref">{{ $p->reference ? 'Ref '.$p->reference : ($p->recordedBy ? 'Recorded by '.\Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($p->recordedBy->name)) : 'Customer claim') }}</span>
                    </span>
                    <span class="rc-c3">{{ $money($p->amount) }}</span>
                </li>
            @endforeach
        </ul>

        <table class="rc-totals" cellpadding="0" cellspacing="0">
            <tr>
                <td class="rc-l">Order total</td>
                <td class="rc-v">{{ $money($quotedTotal) }}</td>
            </tr>
            <tr>
                <td class="rc-l">Amount paid</td>
                <td class="rc-v">{{ $money($totalPaid) }}</td>
            </tr>
            <tr class="rc-grand">
                <td class="rc-l">Balance due</td>
                <td class="rc-v">{{ $money($balanceDue) }}</td>
            </tr>
        </table>
        @if ($overpaid > 0.004)
            <div class="rc-over">Includes an overpayment of {{ $money($overpaid) }} approved by the owner.</div>
        @endif
    </div>

    <table class="rc-foot" cellpadding="0" cellspacing="0"><tr>
        <td style="width:34%">
            <div class="rc-thanks">
                @if ($isVoid)
                    <b>This receipt has been voided.</b> Please contact {{ $shopName }} if you have questions.
                @else
                    <b>Thank you, {{ $customerName }}.</b> Nothing more is owed on this order — keep this receipt for your records.
                @endif
            </div>
        </td>
        <td style="width:30%" class="rc-sig">
            @if ($signatureDataUri)
                <img class="rc-sigimg" src="{{ $signatureDataUri }}" alt="Signature">
                <div class="rc-sigcap">{{ $signerName }}</div>
            @elseif ($signerName !== '')
                <span class="rc-signame">{{ $signerName }}</span>
                <div class="rc-sigcap">Authorized signature</div>
            @else
                <div class="rc-sigcap">Issued by {{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($issuedBy)) }}</div>
            @endif
            @if ($receipt->supersedes)<div class="rc-sigcap">Replaces {{ $receipt->supersedes->receipt_number }}</div>@endif
        </td>
        <td class="rc-qr">
            @if ($pdf)
                <img src="{{ $qrDataUri }}" alt="QR code to order tracking page">
            @else
                {!! $qrSvg !!}
            @endif
            <div class="rc-qrurl">{{ $trackingUrl }}</div>
            <div class="rc-powered">Powered by Relata</div>
        </td>
    </tr></table>
</div>
