<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>Receipt {{ $receipt->receipt_number }} · {{ $shop->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
</head>
<body style="margin:0;background:#f4f6f4;font-family:Arial,sans-serif">
    <main style="max-width:760px;margin:0 auto;padding:24px 16px 48px">
        <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-bottom:12px">
            <button type="button" onclick="window.print()" style="border:1px solid #DCE5DE;background:#fff;border-radius:10px;padding:10px 16px;font:600 14px Arial,sans-serif;cursor:pointer">Print</button>
            <a href="{{ route('public.orders.receipts.pdf', ['shop' => $shop->slug, 'token' => $order->tracking_token]) }}" style="background:#1B4332;color:#fff;border-radius:10px;padding:10px 16px;font:600 14px Arial,sans-serif;text-decoration:none">Download PDF</a>
            <a href="{{ route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]) }}" style="border:1px solid #DCE5DE;background:#fff;border-radius:10px;padding:10px 16px;font:600 14px Arial,sans-serif;color:#1D2420;text-decoration:none">Back to tracking</a>
        </div>
        {!! $documentHtml !!}
        <p style="text-align:center;font-size:12px;color:#66706A;margin-top:16px">Powered by Relata</p>
    </main>
</body>
</html>
