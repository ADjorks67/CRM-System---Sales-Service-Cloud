@extends('layouts.app')

@section('title', 'Payment · '.config('app.name'))

@section('content')
    @php
        $order = $payment->printOrder;
    @endphp
    <div class="mx-auto max-w-4xl space-y-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('payments.index') }}" class="text-sm text-secondary hover:text-primary">← Payments</a>
                <h1 class="mt-2 text-2xl font-semibold">Payment for order {{ $order->reference ?: '#'.$order->id }}</h1>
                <p class="mt-1 text-sm text-secondary"><x-ui.status-badge :status="$payment->recording_status" kind="payment">{{ $payment->recording_status?->label() }}</x-ui.status-badge> · submitted {{ $payment->paid_at?->timezone('Africa/Accra')->format('j M Y, g:ia') }}</p>
            </div>
            <p class="rounded-lg bg-page px-4 py-2 text-xl font-semibold">GH₵ {{ number_format((float) $payment->amount, 2) }}</p>
        </header>

        @if (session('success'))
            <p class="rounded-lg bg-success/10 px-4 py-3 text-sm text-success" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="rounded-lg bg-warning/10 px-4 py-3 text-sm text-primary" role="alert">{{ session('error') }}</p>
        @endif

        <section class="grid gap-4 rounded-xl border border-border bg-surface p-5 sm:grid-cols-2">
            <div>
                <h2 class="mb-3 font-semibold">Customer</h2>
                <p class="font-medium">{{ $order->customer?->name ?: 'Customer' }}</p>
                <p class="text-sm text-secondary">{{ $order->customer?->phone ?: 'No phone provided' }}</p>
                <p class="text-sm text-secondary">{{ $order->customer?->email ?: 'No email provided' }}</p>
            </div>
            <div>
                <h2 class="mb-3 font-semibold">Related order</h2>
                <p class="font-medium">{{ $order->reference ?: '#'.$order->id }} · <x-ui.status-badge :status="$order->status" /></p>
                <p class="text-sm text-secondary">{{ $order->branch?->name ?: 'Main shop' }} · {{ $order->job_type ?: 'Print job' }}</p>
                <a class="mt-2 inline-block text-sm text-accent hover:underline" href="{{ route('orders.show', $order) }}">Open order details</a>
            </div>
            <div>
                <h2 class="mb-3 font-semibold">Payment information</h2>
                <p class="text-sm">{{ $payment->method?->label() }}</p>
                <p class="text-sm text-secondary">Reference: {{ $payment->reference ?: 'Not provided' }}</p>
                <p class="text-sm text-secondary">Submitted by: {{ $payment->recordedBy?->name ?: 'Customer claim' }}</p>
            </div>
            <div>
                <h2 class="mb-3 font-semibold">Current status</h2>
                <p><x-ui.status-badge :status="$payment->recording_status" kind="payment">{{ $payment->recording_status?->label() }}</x-ui.status-badge></p>
                <p class="text-sm text-secondary">Order payment status: <x-ui.status-badge :status="$order->payment_status" kind="payment">{{ ucfirst($order->payment_status) }}</x-ui.status-badge></p>
            </div>
        </section>

        @if ($payment->recording_status?->value === 'awaiting_confirmation')
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning/30 bg-warning/5 p-4">
                <p class="text-sm text-secondary">Check the shop account or receipt before confirming this customer claim.</p>
                <div class="flex gap-2">
                    <form method="post" action="{{ route('payments.confirm', $payment) }}">
                        @csrf
                        <button class="btn btn-primary" type="submit">Confirm payment</button>
                    </form>
                    <form method="post" action="{{ route('payments.reject', $payment) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div>
                            <label class="sr-only" for="rejection_reason">Reason for rejection</label>
                            <input id="rejection_reason" name="reason" required maxlength="500" value="{{ old('reason') }}" class="crm-input min-w-56" placeholder="Reason for rejection">
                            @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn" type="submit">Reject claim</button>
                    </form>
                </div>
            </section>
        @endif

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="mb-4 font-semibold">Payment history</h2>
            <ol class="space-y-4">
                @forelse ($payment->histories as $history)
                    <li class="relative border-l border-border pl-4">
                        <span class="absolute -left-1 top-1 h-2 w-2 rounded-full bg-accent"></span>
                        <p class="text-sm font-medium">
                            {{ $history->to_status === 'awaiting_confirmation' ? 'Payment submitted for review' : 'Payment '.$history->to_status }}
                        </p>
                        <p class="text-xs text-muted">
                            {{ $history->created_at?->timezone('Africa/Accra')->format('j M Y, g:ia') }}
                            @if ($history->changedBy)
                                · {{ $history->changedBy->name }}
                            @elseif ($history->to_status === 'awaiting_confirmation')
                                · Customer
                            @endif
                        </p>
                        @if ($history->rejection_reason)
                            <p class="mt-1 text-sm text-secondary">Reason: {{ $history->rejection_reason }}</p>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-secondary">No payment history is available.</li>
                @endforelse
            </ol>
        </section>
    </div>
@endsection
