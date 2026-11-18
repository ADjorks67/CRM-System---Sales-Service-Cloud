@extends('layouts.app')

@section('title', 'Payments · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">Payments</h1>
                <p class="mt-1 text-sm text-secondary">Review claims and keep in-person payment records together.</p>
            </div>
            <a class="btn btn-primary" href="{{ route('payments.record.orders') }}">Record an in-person payment</a>
        </header>

        @if (session('error'))
            <p class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-primary" role="alert">{{ session('error') }}</p>
        @endif
        @if (session('success'))
            <p class="rounded-lg border border-accent/30 bg-accent/10 px-4 py-3 text-sm text-accent" role="status">{{ session('success') }}</p>
        @endif

        @php
            $tabs = [
                'pending' => 'Pending',
                'confirmed' => 'Confirmed',
                'rejected' => 'Rejected',
            ];
            $emptyMessages = [
                'pending' => 'No payment claims are waiting for review.',
                'confirmed' => 'No confirmed payments have been recorded.',
                'rejected' => 'No rejected payment claims.',
            ];
        @endphp

        <nav class="flex gap-2 overflow-x-auto border-b border-border" aria-label="Payment status">
            @foreach ($tabs as $status => $label)
                <a
                    href="{{ route('payments.index', ['status' => $status]) }}"
                    @class([
                        'inline-flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3 text-sm font-medium',
                        'border-accent text-primary' => $selectedStatus === $status,
                        'border-transparent text-secondary hover:text-primary' => $selectedStatus !== $status,
                    ])
                    @if ($selectedStatus === $status) aria-current="page" @endif
                >
                    {{ $label }}
                    <span class="rounded-full bg-page px-2 py-0.5 text-xs tabular-nums">{{ $counts[$status] }}</span>
                </a>
            @endforeach
        </nav>

        <section class="overflow-hidden rounded-xl border border-border bg-surface" aria-label="{{ $tabs[$selectedStatus] }} payments">
            @forelse ($payments as $payment)
                <article class="grid gap-3 border-b border-border px-4 py-4 last:border-b-0 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,0.8fr)_minmax(0,1.1fr)_auto] sm:items-center">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-primary">{{ $payment->printOrder?->customer?->name ?: 'Customer' }}</p>
                        <a class="text-xs text-secondary hover:text-primary hover:underline" href="{{ route('orders.show', $payment->printOrder) }}">
                            Order {{ $payment->printOrder?->reference ?: '#'.$payment->print_order_id }}
                        </a>
                    </div>
                    <div>
                        <p class="text-xs text-muted">Amount</p>
                        <p class="font-medium tabular-nums">GH₵ {{ number_format((float) $payment->amount, 2) }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-muted">Method · date</p>
                        <p class="text-sm">{{ $payment->method?->label() }} · {{ $payment->paid_at?->timezone('Africa/Accra')->format('j M, g:ia') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span @class([
                            'inline-flex w-fit rounded-full px-2.5 py-1 text-xs font-medium',
                            'bg-warning/10 text-warning' => $payment->recording_status === \App\Enums\PaymentRecordingStatus::AwaitingConfirmation,
                            'bg-accent/10 text-accent' => in_array($payment->recording_status, [\App\Enums\PaymentRecordingStatus::Confirmed, \App\Enums\PaymentRecordingStatus::Recorded], true),
                            'bg-page text-muted' => $payment->recording_status === \App\Enums\PaymentRecordingStatus::Rejected,
                        ])>{{ $payment->recording_status?->label() }}</span>
                        <a class="btn btn-secondary w-fit" href="{{ route('payments.show', $payment) }}">View details</a>
                    </div>
                </article>
            @empty
                <p class="px-4 py-10 text-center text-sm text-secondary">{{ $emptyMessages[$selectedStatus] }}</p>
            @endforelse
        </section>

        @if ($payments->hasPages())
            <div>{{ $payments->links() }}</div>
        @endif
    </div>
@endsection
