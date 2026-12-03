<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>Quotation {{ $quotation->reference }} · {{ $shop->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        body{margin:0;background:#f4f6f4;font-family:Arial,sans-serif}
        main{max-width:760px;margin:0 auto;padding:24px 16px 48px}
        .actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-bottom:12px}
        .actions a,.actions button{border:1px solid #DCE5DE;background:#fff;border-radius:10px;padding:10px 16px;font:600 14px Arial,sans-serif;cursor:pointer;color:#1D2420;text-decoration:none}
        .respond{display:flex;gap:8px;justify-content:center;margin-top:16px}
        .respond button{border:none;border-radius:10px;padding:12px 28px;font:700 15px Arial,sans-serif;cursor:pointer}
        .accept{background:#1B4332;color:#fff}
        .decline{background:#fff;color:#1D2420;border:1px solid #DCE5DE}
        .note{ text-align:center;font-size:12px;color:#66706A;margin-top:16px}
    </style>
</head>
<body>
    <main>
        <div class="actions">
            <button type="button" onclick="window.print()">Print</button>
            <a href="{{ route('public.orders.billing.quotation.pdf', ['shop' => $shop->slug, 'token' => $quotation->public_token]) }}">Download PDF</a>
        </div>
        {!! $documentHtml !!}
        @if ($canRespond)
            <div class="respond">
                <form method="post" action="{{ route('public.orders.billing.quotation.respond', ['shop' => $shop->slug, 'token' => $quotation->public_token]) }}">
                    @csrf
                    <input type="hidden" name="decision" value="accept">
                    <button type="submit" class="accept">Accept quotation</button>
                </form>
                <form method="post" action="{{ route('public.orders.billing.quotation.respond', ['shop' => $shop->slug, 'token' => $quotation->public_token]) }}">
                    @csrf
                    <input type="hidden" name="decision" value="decline">
                    <button type="submit" class="decline">Decline</button>
                </form>
            </div>
        @endif
        @if (session('success'))
            <p class="note">{{ session('success') }}</p>
        @endif
        <p class="note">Powered by Relata</p>
    </main>
</body>
</html>
