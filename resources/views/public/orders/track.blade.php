<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Track {{ $order->reference }} — {{ $shop->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <main class="mx-auto max-w-lg px-4 py-10">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ $order->reference }}</h1>
        <p class="mt-2 text-sm text-[var(--text-secondary)]">Hello {{ $order->customer?->name }}. Here is the status of your order only.</p>

        <dl class="mt-8 space-y-4 rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--surface)] p-5 text-sm">
            <div>
                <dt class="text-[var(--text-muted)]">Status</dt>
                <dd class="mt-1 font-medium">{{ $order->status?->label() ?? $order->status }}</dd>
            </div>
            <div>
                <dt class="text-[var(--text-muted)]">Job</dt>
                <dd class="mt-1">{{ str_replace('_', ' ', $order->job_type) }} · qty {{ $order->quantity }}</dd>
            </div>
            <div>
                <dt class="text-[var(--text-muted)]">Requested pickup</dt>
                <dd class="mt-1">{{ $order->requested_deadline_at?->timezone('Africa/Accra')->format('D, j M Y g:i A') ?? 'Not set' }}</dd>
            </div>
            <div>
                <dt class="text-[var(--text-muted)]">Confirmed pickup</dt>
                <dd class="mt-1">{{ $order->confirmed_deadline_at?->timezone('Africa/Accra')->format('D, j M Y g:i A') ?? 'Waiting for the shop' }}</dd>
            </div>
            <div>
                <dt class="text-[var(--text-muted)]">Price</dt>
                <dd class="mt-1">{{ $order->quoted_amount !== null ? 'GH₵ '.number_format((float) $order->quoted_amount, 2) : 'Shop will confirm' }}</dd>
            </div>
            <div>
                <dt class="text-[var(--text-muted)]">Payment</dt>
                <dd class="mt-1">{{ ucfirst($order->payment_status) }}</dd>
            </div>
        </dl>
    </main>
</body>
</html>
