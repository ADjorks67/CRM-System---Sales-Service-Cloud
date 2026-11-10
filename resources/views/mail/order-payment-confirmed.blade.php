<x-mail::message>
# Payment confirmed

@if ($audience === 'customer')
Hi {{ $order->customer?->name ?? 'there' }},

We confirmed a payment on your print order **{{ $order->reference }}**.
@else
A payment was confirmed for order **{{ $order->reference }}**.
@endif

- **Amount:** {{ strtoupper($payment->currency) }} {{ number_format((float) $payment->amount, 2) }}
- **Method:** {{ $payment->method?->value ?? '—' }}
- **Reference:** {{ $payment->reference ?: '—' }}
- **Order balance paid:** {{ number_format((float) $order->amount_paid, 2) }} / {{ number_format((float) ($order->quoted_amount ?? 0), 2) }}

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
