<section class="form-section">
    <header class="form-section__header">
        <h2>Payment summary</h2>
        <p>Payment entry and review are handled in the Payments workspace.</p>
    </header>
    @include('orders._payments', ['order' => $order, 'depositRequired' => $depositRequired ?? 0])
</section>

<section class="form-section">
    <header class="form-section__header">
        <h2>Payments</h2>
        <p>Every recorded payment and claim on this order. Reversed payments stay visible for audit.</p>
    </header>

    @php
        $orderPayments = $order->payments->sortBy([['paid_at', 'asc'], ['id', 'asc']])->values();
        $canReverse = auth()->user()->can('reversePayments', $order);
        $orderReceipt = app(\App\Services\Receipts\OrderReceiptService::class)->latestFor($order);
    @endphp

    @if ($orderReceipt)
        <p class="mb-3 text-sm">
            Receipt <strong>{{ $orderReceipt->receipt_number }}</strong>{{ $orderReceipt->isVoided() ? ' (voided)' : '' }}
            · <a class="text-accent hover:underline" href="{{ route('orders.receipts.show', $order) }}">View</a>
            · <a class="text-accent hover:underline" href="{{ route('orders.receipts.pdf', $order) }}">Download PDF</a>
        </p>
    @endif

    @if ($orderPayments->isEmpty())
        <p class="text-sm text-secondary">No payments recorded yet.</p>
    @else
        <ul class="divide-y divide-border">
            @foreach ($orderPayments as $payment)
                @php
                    $isReversal = $payment->entry_type === 'reversal';
                    $reversalHistory = $payment->histories
                        ->where('to_status', 'reversed')
                        ->sortByDesc('id')
                        ->first();
                    $reversalEntry = $isReversal ? null : $orderPayments->firstWhere('reverses_payment_id', $payment->id);
                    $reversible = ! $isReversal
                        && $payment->gateway === 'manual'
                        && in_array($payment->recording_status?->value, ['recorded', 'confirmed'], true)
                        && $reversalEntry === null;
                @endphp
                <li class="py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-medium">
                                @if ($isReversal)
                                    Reversal of payment #{{ $payment->reverses_payment_id }}
                                @else
                                    {{ $payment->method?->label() ?? 'Payment' }}
                                    @if ($payment->reference) · ref {{ $payment->reference }} @endif
                                @endif
                            </p>
                            <p class="text-xs text-muted">
                                {{ $payment->paid_at?->timezone('Africa/Accra')->format('j M Y, g:ia') }}
                                · {{ $isReversal ? 'by '.$payment->recordedBy?->name : 'recorded by '.($payment->recordedBy?->name ?? 'customer claim') }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="font-medium tabular-nums">GH₵ {{ number_format((float) $payment->amount, 2) }}</span>
                            <x-ui.status-badge :status="$payment->recording_status" kind="payment">{{ $payment->recording_status?->label() }}</x-ui.status-badge>
                        </div>
                    </div>

                    @if ($isReversal && $reversalHistory?->rejection_reason)
                        <p class="mt-1 text-xs text-secondary">Reason: {{ $reversalHistory->rejection_reason }}</p>
                    @endif

                    @if (! $isReversal && $payment->recording_status?->value === 'reversed')
                        <p class="mt-1 text-xs text-error">
                            Reversed{{ $reversalHistory?->created_at ? ' on '.$reversalHistory->created_at->timezone('Africa/Accra')->format('j M Y, g:ia') : '' }}
                            {{ $reversalHistory?->changedBy ? 'by '.$reversalHistory->changedBy->name : '' }}
                            {{ $reversalHistory?->rejection_reason ? 'because '.$reversalHistory->rejection_reason : '' }}
                        </p>
                    @endif

                    @if ($reversible && $canReverse)
                        <details class="mt-2">
                            <summary class="cursor-pointer text-xs font-medium text-secondary hover:text-primary">Reverse this payment</summary>
                            <form method="post" action="{{ route('payments.reverse', $payment) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="min-w-56 flex-1">
                                    <label class="form-label" for="reverse-reason-{{ $payment->id }}">Reason for reversal</label>
                                    <input id="reverse-reason-{{ $payment->id }}" name="reason" required minlength="10" maxlength="500" class="crm-input" placeholder="e.g. Customer returned the cash, wrong amount">
                                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="btn btn-danger">Reverse payment</button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
