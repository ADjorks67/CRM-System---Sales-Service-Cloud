@extends('layouts.app')

@section('title', 'Record payment · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <a href="{{ route('payments.record.orders') }}" class="text-sm text-secondary hover:text-primary">← Choose another order</a>
            <h1 class="mt-2 text-2xl font-semibold">Record a payment</h1>
            <p class="mt-1 text-sm text-secondary">Order {{ $order->reference ?: '#'.$order->id }} · {{ $order->customer?->name ?: 'Customer' }}</p>
        </header>

        <section class="grid gap-4 rounded-xl border border-border bg-surface p-4 sm:grid-cols-3">
            <div><p class="text-xs text-muted">Order total</p><p class="mt-1 font-medium">{{ $order->quoted_amount !== null ? 'GH₵ '.number_format((float) $order->quoted_amount, 2) : 'Not set' }}</p></div>
            <div><p class="text-xs text-muted">Paid so far</p><p class="mt-1 font-medium">GH₵ {{ $order->amountPaidFormatted() }}</p></div>
            <div><p class="text-xs text-muted">Outstanding balance</p><p class="mt-1 font-medium">GH₵ {{ $order->balanceDue() }}</p></div>
        </section>

        <form method="post" action="{{ route('payments.record.store', $order) }}" class="space-y-4 rounded-xl border border-border bg-surface p-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="amount">Amount (GH₵)</label>
                    <input id="amount" type="number" step="0.01" min="0.01" max="9999999.99" name="amount" required value="{{ old('amount') }}" class="crm-input">
                    @error('amount')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label" for="method">Payment method</label>
                    <select id="method" name="method" required class="crm-input">
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method->value }}" @selected(old('method', 'cash') === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                    @error('method')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label" for="paid_at">Payment date</label>
                    <input id="paid_at" type="datetime-local" name="paid_at" value="{{ old('paid_at', now('Africa/Accra')->format('Y-m-d\TH:i')) }}" class="crm-input">
                    @error('paid_at')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label" for="reference">Reference <span class="opt">(optional)</span></label>
                    <input id="reference" name="reference" maxlength="120" value="{{ old('reference') }}" class="crm-input" placeholder="Receipt or transfer reference">
                    @error('reference')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="notes">Notes <span class="opt">(optional)</span></label>
                    <textarea id="notes" name="notes" maxlength="2000" rows="2" class="crm-input">{{ old('notes') }}</textarea>
                    @error('notes')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="overpayment_reason">Overpayment reason <span class="opt">(owner only, when paying more than the balance)</span></label>
                    <input id="overpayment_reason" name="overpayment_reason" maxlength="500" value="{{ old('overpayment_reason') }}" class="crm-input" placeholder="Required only when the amount is more than GH₵ {{ $order->balanceDue() }}">
                    @error('overpayment_reason')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <a class="btn" href="{{ route('orders.show', $order) }}">Cancel</a>
                <button class="btn btn-primary" type="submit">Save payment</button>
            </div>
        </form>
    </div>
@endsection
