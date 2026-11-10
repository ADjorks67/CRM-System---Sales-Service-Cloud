@extends('layouts.app')

@section('title', 'Billing — '.config('app.name'))

@section('content')
    <div class="mb-6">
        <p class="text-xs uppercase tracking-wide text-muted">Subscription</p>
        <h1 class="text-2xl font-semibold">Plans &amp; billing</h1>
        <p class="mt-2 text-sm text-secondary">Selecting a plan is not payment. Relata activates only after Paystack verifies a successful charge.</p>
    </div>

    @if (session('success'))
        <p class="mb-4 rounded border border-border bg-surface px-3 py-2 text-sm text-accent" role="status">{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded border border-error bg-surface px-3 py-2 text-sm text-error" role="alert">{{ session('error') }}</p>
    @endif
    @error('plan')
        <p class="mb-4 rounded border border-error bg-surface px-3 py-2 text-sm text-error" role="alert">{{ $message }}</p>
    @enderror

    <section class="form-section mb-6">
        <header class="form-section__header">
            <h2>Current status</h2>
        </header>
        @if ($subscription)
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-muted">Plan</dt><dd class="font-medium">{{ $subscription->plan?->name }} ({{ $subscription->plan?->tier }})</dd></div>
                <div><dt class="text-muted">Status</dt><dd class="font-medium">{{ $subscription->statusEnum()?->label() ?? $subscription->status }}</dd></div>
                <div><dt class="text-muted">Period end</dt><dd>{{ $subscription->ends_at?->timezone('Africa/Accra')->format('j M Y') ?? '—' }}</dd></div>
                <div><dt class="text-muted">Last payment ref</dt><dd class="break-all text-xs">{{ $subscription->last_payment_reference ?: '—' }}</dd></div>
            </dl>
        @else
            <p class="text-sm text-secondary">No subscription yet.</p>
        @endif
        @if (! $paystackConfigured)
            <p class="mt-4 text-sm text-warning">Paystack is not configured. Set <code>PAYSTACK_SECRET_KEY</code> (test key) before checkout.</p>
        @endif
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($plans as $plan)
            @php
                $available = $plan->checkout_enabled && (float) $plan->price_ghs > 0;
                $isCurrent = $subscription && (int) $subscription->plan_id === (int) $plan->id;
            @endphp
            <section class="form-section {{ $plan->isGrowth() ? 'form-section--accent' : '' }}">
                <header class="form-section__header">
                    <h2>{{ $plan->name }}</h2>
                    <p>
                        @if ($available)
                            {{ $plan->formattedPrice() }} / {{ $plan->billing_interval }}
                        @elseif ($plan->isGrowth())
                            Price not configured — checkout disabled
                        @else
                            Checkout unavailable
                        @endif
                    </p>
                </header>
                <ul class="mb-4 list-disc space-y-1 pl-5 text-sm text-secondary">
                    @foreach (($plan->features ?? []) as $feature)
                        <li>{{ str_replace('_', ' ', $feature) }}</li>
                    @endforeach
                    <li>{{ $plan->branch_limit }} branch limit · {{ $plan->storage_limit_gb }} GB storage · {{ $plan->monthly_order_limit }} orders/month · {{ $plan->staff_limit }} staff seat(s)</li>
                    @if ($plan->isGrowth())
                        <li>Roles: Shop Owner, Shop Manager, Shop Assistant, Designer, Production Staff, Cashier (+ Platform Administrator for Relata ops)</li>
                    @endif
                </ul>
                @if ($subscription?->isActive() && $isCurrent)
                    <p class="text-sm text-accent">Active on this plan.</p>
                @elseif ($available && $paystackConfigured)
                    <form method="post" action="{{ route('billing.checkout') }}">
                        @csrf
                        <input type="hidden" name="plan_code" value="{{ $plan->code }}">
                        <button class="btn btn-primary" type="submit">
                            {{ $subscription?->isActive() ? 'Switch / renew with Paystack' : 'Pay with Paystack' }}
                        </button>
                    </form>
                @elseif ($plan->isGrowth() && ! $available)
                    <button class="btn" type="button" disabled>Growth not available yet</button>
                @else
                    <button class="btn" type="button" disabled>Checkout unavailable</button>
                @endif
            </section>
        @endforeach
    </div>

    @if ($latestCheckout)
        <p class="mt-6 text-xs text-muted">Latest checkout: {{ $latestCheckout->reference }} · {{ $latestCheckout->status }} · GH₵ {{ number_format((float) $latestCheckout->amount, 2) }}</p>
    @endif
@endsection
