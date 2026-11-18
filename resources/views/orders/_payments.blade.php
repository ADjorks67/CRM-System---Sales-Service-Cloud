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
    <div class="payment-summary__item">
        <dt>Outstanding balance</dt>
        <dd>GH₵ {{ $order->balanceDue() }}</dd>
    </div>
</dl>

<p class="mb-4 text-xs text-muted">Payment status: <strong class="text-text">{{ ucfirst($order->payment_status) }}</strong> · kept separate from production status.</p>

<p class="text-sm text-secondary">Payment entry and review are handled in the Payments workspace.</p>
<a class="btn btn-secondary" href="{{ route('payments.record.order', $order) }}">Record payment</a>
