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

    @php
        $starterBullets = [
            '1 branch',
            'Online order link and QR code',
            'Customer files and voice notes',
            'Order tracking page for your customers',
            'Cash and Mobile Money payments',
            'Receipts',
            'WhatsApp sharing',
            'Daily dashboard and basic insights',
            'Owner + 1 assistant',
            'Unlimited orders',
            '5 GB file storage',
        ];
        $growthBullets = [
            'Everything in Starter',
            'Up to 10 branches',
            'Up to 25 staff with role-based access',
            'Formal quotations and invoices',
            'Advanced reports and job assignment',
            '25 GB file storage',
        ];
    @endphp

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($plans as $plan)
            @php
                $isGrowth = $plan->isGrowth();
                $isCurrent = $subscription && (int) $subscription->plan_id === (int) $plan->id && $subscription->isActive();
                $comingSoon = $isGrowth && ! $growthEnabled;
                $available = ! $comingSoon && $plan->checkout_enabled && (float) $plan->price_ghs > 0;
                $bullets = $isGrowth ? $growthBullets : $starterBullets;
                $showStorageMeter = $storageUsage !== null && (int) $storageUsage['plan_id'] === (int) $plan->id;
                $storagePercent = $showStorageMeter && $storageUsage['limit_bytes'] > 0
                    ? min(100, (int) round($storageUsage['used_bytes'] / $storageUsage['limit_bytes'] * 100))
                    : 0;
            @endphp
            <section class="form-section {{ $isGrowth ? 'form-section--accent' : '' }}">
                <header class="form-section__header">
                    <h2>{{ $comingSoon ? 'Growth, coming soon' : $plan->name }}</h2>
                    <p>
                        @if (! $comingSoon && (float) $plan->price_ghs > 0)
                            GH₵ {{ number_format((float) $plan->price_ghs, 2) }} / {{ $plan->billing_interval === 'monthly' ? 'month' : $plan->billing_interval }}
                        @endif
                    </p>
                </header>
                @if ($comingSoon)
                    <p class="mb-4 text-sm text-secondary">For expanding shops: more branches and staff, quotations, invoices and advanced reports.</p>
                    @if ($growthInterestRecorded)
                        <p class="text-sm text-accent">You're on the list — we'll let you know when Growth is ready.</p>
                    @else
                        <form method="post" action="{{ route('billing.growth-interest') }}">
                            @csrf
                            <button class="btn btn-secondary" type="submit">Tell me when it's ready</button>
                        </form>
                    @endif
                @else
                    <ul class="mb-4 list-disc space-y-1 pl-5 text-sm text-secondary">
                        @foreach ($bullets as $bullet)
                            <li>{{ $bullet }}</li>
                        @endforeach
                    </ul>
                    @if ($showStorageMeter)
                        <div class="mb-4">
                            <div class="flex justify-between text-xs text-muted">
                                <span>Storage used</span>
                                <span>{{ number_format($storageUsage['used_bytes'] / 1073741824, 1) }} of {{ $storageUsage['limit_gb'] }} GB</span>
                            </div>
                            <div class="mt-1 h-2 w-full overflow-hidden rounded bg-border" role="img" aria-label="{{ $storagePercent }}% of storage used">
                                <div class="h-full rounded bg-accent" style="width: {{ $storagePercent }}%"></div>
                            </div>
                            @if ($storagePercent >= 80)
                                <p class="mt-2 text-sm text-warning">You're near your storage limit — remove old files or upgrade your plan to free up space.</p>
                            @endif
                        </div>
                    @endif
                    @if ($isCurrent)
                        <span class="crm-status-badge crm-status-badge--success">Current plan</span>
                    @elseif ($available && $paystackConfigured)
                        <form method="post" action="{{ route('billing.checkout') }}">
                            @csrf
                            <input type="hidden" name="plan_code" value="{{ $plan->code }}">
                            <button class="btn btn-primary" type="submit">
                                {{ $subscription?->isActive() ? 'Switch / renew with Paystack' : 'Pay with Paystack' }}
                            </button>
                        </form>
                    @else
                        <button class="btn" type="button" disabled>Unavailable</button>
                    @endif
                @endif
            </section>
        @endforeach
    </div>

    @if ($latestCheckout)
        <p class="mt-6 text-xs text-muted">Latest checkout: {{ $latestCheckout->reference }} · {{ $latestCheckout->status }} · GH₵ {{ number_format((float) $latestCheckout->amount, 2) }}</p>
    @endif
@endsection
