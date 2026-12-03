<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Order {{ $order->reference }} — {{ $shop->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <main class="mx-auto max-w-lg px-4 py-10">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-2xl font-semibold">Order received</h1>
        <p class="mt-3 text-sm text-[var(--text-secondary)]">Keep this reference and tracking link. The shop will confirm price and pickup time.</p>

        <div class="mt-8 rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--surface)] p-5">
            <p class="text-xs uppercase tracking-wide text-[var(--text-muted)]">Order reference</p>
            <p class="mt-1 text-2xl font-semibold text-[var(--accent)]">{{ $order->reference }}</p>
            @if (! empty($estimate))
                <p class="mt-4 text-sm text-[var(--text-secondary)]">Provisional estimate: <strong class="text-[var(--text)]">GH₵ {{ number_format((float) $estimate['amount'], 2) }}</strong> — the shop will confirm the final price.</p>
            @endif
            <p class="mt-4 text-sm">Tracking link (private — do not share publicly):</p>
            <a class="mt-1 block break-all text-sm text-[var(--accent)] underline" href="{{ $trackingUrl }}">{{ $trackingUrl }}</a>
        </div>

        <a class="btn btn-primary mt-8 inline-flex min-h-11" href="{{ $trackingUrl }}">View order status</a>
    </main>
    @include('partials.legal-footer')
</body>
</html>
