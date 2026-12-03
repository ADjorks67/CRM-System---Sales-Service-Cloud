<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>Invoice {{ $invoice->reference }} · {{ $shop->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        body{margin:0;background:#f4f6f4;font-family:Arial,sans-serif}
        main{max-width:760px;margin:0 auto;padding:24px 16px 48px}
        .actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-bottom:12px}
        .actions a,.actions button{border:1px solid #DCE5DE;background:#fff;border-radius:10px;padding:10px 16px;font:600 14px Arial,sans-serif;cursor:pointer;color:#1D2420;text-decoration:none}
        .note{ text-align:center;font-size:12px;color:#66706A;margin-top:16px}
    </style>
</head>
<body>
    <main>
        <div class="actions">
            <button type="button" onclick="window.print()">Print</button>
            <a href="{{ route('public.orders.billing.invoice.pdf', ['shop' => $shop->slug, 'token' => $invoice->public_token]) }}">Download PDF</a>
        </div>
        {!! $documentHtml !!}
        <p class="note">Powered by Relata</p>
    </main>
</body>
</html>
