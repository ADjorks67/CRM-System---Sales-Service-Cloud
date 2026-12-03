<dl class="payment-summary">
    <div class="payment-summary__item">
        <dt>Quoted price</dt>
        <dd>{{ $order->quoted_amount !== null ? 'GH₵ '.number_format((float) $order->quoted_amount, 2) : 'Not set' }}</dd>
    </div>
    <div class="payment-summary__item">
        <dt>Deposit required</dt>
        <dd>{{ $depositRequired > 0 ? 'GH₵ '.number_format($depositRequired, 2) : 'None' }}</dd>
    </div>
    <div class="payment-summary__item">
        <dt>Amount paid</dt>
        <dd>GH₵ {{ $order->amountPaidFormatted() }}</dd>
    </div>
    <div @class(['payment-summary__item', 'payment-summary__item--outstanding', 'is-positive' => (float) $order->balanceDue() > 0, 'is-clear' => (float) $order->balanceDue() <= 0])>
        <dt>Outstanding balance</dt>
        <dd>GH₵ {{ $order->balanceDue() }}</dd>
    </div>
</dl>

<p class="mb-4 text-xs text-muted">Payment status: <x-ui.status-badge :status="$order->payment_status" kind="payment">{{ ucfirst($order->payment_status) }}</x-ui.status-badge> · kept separate from production status.</p>

<p class="text-sm text-secondary">Payment entry and review are handled in the Payments workspace.</p>
@if ($order->isFullyPaid())
    <x-ui.status-badge :status="'paid'" kind="payment">Paid in full</x-ui.status-badge>
@else
    <a class="btn btn-secondary" href="{{ route('payments.record.order', $order) }}">Record payment</a>
@endif
