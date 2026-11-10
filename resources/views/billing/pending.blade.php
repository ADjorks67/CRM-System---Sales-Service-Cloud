@extends('layouts.app')

@section('title', 'Confirming payment — '.config('app.name'))

@section('content')
    <div class="form-section max-w-xl">
        <header class="form-section__header">
            <h2>Confirming payment</h2>
            <p>Browser redirects are not trusted. Relata waits for Paystack verification (webhook or server-side verify).</p>
        </header>

        @if (session('success'))
            <p class="mb-4 text-sm text-accent" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="mb-4 text-sm text-error" role="alert">{{ session('error') }}</p>
        @endif

        @if ($isActive)
            <p class="text-sm">Subscription is active.</p>
            <a class="btn btn-primary mt-4" href="{{ route('billing.success') }}">Continue</a>
        @else
            <dl class="space-y-2 text-sm">
                <div><dt class="text-muted">Reference</dt><dd class="break-all">{{ $checkout?->reference ?? '—' }}</dd></div>
                <div><dt class="text-muted">Checkout status</dt><dd>{{ $checkout?->status ?? 'unknown' }}</dd></div>
                <div><dt class="text-muted">Subscription</dt><dd>{{ $subscription?->status ?? 'pending' }}</dd></div>
            </dl>
            <div class="mt-6 flex flex-wrap gap-2">
                <a class="btn" href="{{ route('billing.pending', ['reference' => $checkout?->reference]) }}">Refresh status</a>
                <a class="btn btn-primary" href="{{ route('billing.index') }}">Retry / change plan</a>
            </div>
        @endif
    </div>
    @if (! $isActive)
        <script>
            setTimeout(() => window.location.reload(), 8000);
        </script>
    @endif
@endsection
