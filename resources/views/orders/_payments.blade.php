@php
    use App\Enums\PaymentMethod;
    $depositRequired = $depositRequired ?? 0.0;
@endphp

@if (session('success'))
    <p class="mb-3 rounded border border-border bg-page px-3 py-2 text-sm text-accent" role="status">{{ session('success') }}</p>
@endif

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

<form method="post" action="{{ route('orders.payments.store', $order) }}" class="mb-6 space-y-3" id="record-payment-form">
    @csrf
    <div class="grid gap-3 md:grid-cols-2">
        <div>
            <label class="form-label" for="payment_amount">Amount (GH₵) <span class="req">*</span></label>
            <input id="payment_amount" type="number" step="0.01" min="0.01" name="amount" required value="{{ old('amount') }}" class="crm-input" placeholder="0.00">
            @error('amount')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label" for="payment_method">Payment method <span class="req">*</span></label>
            <select id="payment_method" name="method" required class="crm-input">
                @foreach (PaymentMethod::cases() as $method)
                    <option value="{{ $method->value }}" @selected(old('method', 'cash') === $method->value)>{{ $method->label() }}</option>
                @endforeach
            </select>
            @error('method')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label" for="payment_paid_at">Payment date</label>
            <input id="payment_paid_at" type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\TH:i')) }}" class="crm-input">
            @error('paid_at')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label" for="payment_reference">Reference <span class="opt">(optional)</span></label>
            <input id="payment_reference" name="reference" value="{{ old('reference') }}" class="crm-input" placeholder="MoMo / receipt number">
            @error('reference')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label class="form-label" for="payment_notes">Notes <span class="opt">(optional)</span></label>
            <input id="payment_notes" name="notes" value="{{ old('notes') }}" class="crm-input" placeholder="Deposit, balance payment, walk-in cash…">
            @error('notes')<p class="form-error">{{ $message }}</p>@enderror
        </div>
    </div>
    <button class="btn btn-primary" type="submit" id="record-payment-submit">Record payment</button>
</form>

<h3 class="mb-2 text-sm font-semibold text-muted">Payment history</h3>
@forelse ($order->payments as $payment)
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border py-3 text-sm first:border-0">
        <div>
            <p>
                GH₵ {{ number_format((float) $payment->amount, 2) }}
                · {{ $payment->method?->label() }}
                · {{ $payment->recording_status?->label() }}
            </p>
            <p class="text-xs text-muted">
                {{ $payment->paid_at?->timezone('Africa/Accra')->format('j M Y g:ia') }}
                @if ($payment->reference) · Ref {{ $payment->reference }} @endif
                @if ($payment->recordedBy) · by {{ $payment->recordedBy->name }} @endif
                @if ($payment->notes) · {{ $payment->notes }} @endif
            </p>
        </div>
        @if ($payment->recording_status?->value === 'awaiting_confirmation')
            <div class="flex gap-2">
                <form method="post" action="{{ route('orders.payments.confirm', [$order, $payment]) }}">@csrf<button class="btn btn-primary" type="submit">Confirm</button></form>
                <form method="post" action="{{ route('orders.payments.reject', [$order, $payment]) }}">@csrf<button class="btn" type="submit">Reject</button></form>
            </div>
        @endif
    </div>
@empty
    <p class="text-sm text-secondary">No payments recorded yet.</p>
@endforelse

<script>
    document.getElementById('record-payment-form')?.addEventListener('submit', function () {
        const btn = document.getElementById('record-payment-submit');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Recording…';
        }
    });
</script>
