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
                @php $orderReceipt = app(\App\Services\Receipts\OrderReceiptService::class)->latestFor($order); @endphp
                @if ($orderReceipt)
                    <a class="mt-1 inline-block text-sm text-accent hover:underline" href="{{ route('orders.receipts.show', $order) }}">Receipt {{ $orderReceipt->receipt_number }}{{ $orderReceipt->isVoided() ? ' (void)' : '' }}</a>
                @endif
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

        @php
            $reversalEntry = $payment->entry_type === 'payment'
                ? $payment->reversal->sortByDesc('id')->first()
                : null;
            $reversible = $payment->entry_type === 'payment'
                && $payment->gateway === 'manual'
                && in_array($payment->recording_status?->value, ['recorded', 'confirmed'], true)
                && $reversalEntry === null
                && auth()->user()->can('reversePayments', $order);
        @endphp

        @if ($payment->entry_type === 'reversal')
            <section class="rounded-xl border border-error/30 bg-error/5 p-4">
                <h2 class="font-semibold">Reversal entry</h2>
                <p class="mt-1 text-sm text-secondary">
                    This entry reverses payment #{{ $payment->reverses_payment_id }} for GH₵ {{ number_format((float) $payment->amount, 2) }}.
                    @if ($payment->notes) Reason: {{ $payment->notes }} @endif
                </p>
            </section>
        @endif

        @if ($payment->recording_status?->value === 'reversed')
            <section class="rounded-xl border border-error/30 bg-error/5 p-4">
                <h2 class="font-semibold">This payment was reversed</h2>
                @php $reversalHistory = $payment->histories->where('to_status', 'reversed')->sortByDesc('id')->first(); @endphp
                <p class="mt-1 text-sm text-secondary">
                    {{ $reversalHistory?->created_at?->timezone('Africa/Accra')->format('j M Y, g:ia') }}
                    @if ($reversalHistory?->changedBy) · by {{ $reversalHistory->changedBy->name }} @endif
                    @if ($reversalHistory?->rejection_reason) · {{ $reversalHistory->rejection_reason }} @endif
                </p>
            </section>
        @endif

        @if ($reversible)
            <section class="rounded-xl border border-border bg-surface p-5">
                <h2 class="mb-3 font-semibold">Reverse this payment</h2>
                <p class="mb-3 text-sm text-secondary">The original record is kept for audit and the order balance is recalculated. A reason is required.</p>
                <form method="post" action="{{ route('payments.reverse', $payment) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-64 flex-1">
                        <label class="form-label" for="reverse_reason">Reason for reversal</label>
                        <input id="reverse_reason" name="reason" required minlength="10" maxlength="500" value="{{ old('reason') }}" class="crm-input" placeholder="e.g. Customer returned the cash, wrong amount">
                        @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="btn btn-danger">Reverse payment</button>
                </form>
            </section>
        @endif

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
