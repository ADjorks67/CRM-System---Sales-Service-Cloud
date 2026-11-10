@extends('layouts.app')
@section('title', 'Cashier · '.config('app.name'))
@section('content')
    <h1 class="mb-6 text-2xl font-semibold">Cashier</h1>
    <section class="mb-6 rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase text-muted">Payments to confirm</h2>
        <ul class="mt-3 space-y-2 text-sm">
            @forelse ($data['payments'] as $payment)
                <li class="flex justify-between gap-3">
                    <span>GH₵ {{ number_format((float) $payment->amount, 2) }} · {{ $payment->printOrder?->reference }}</span>
                    <a class="text-accent underline" href="{{ route('orders.show', $payment->printOrder) }}#payments">Open</a>
                </li>
            @empty
                <li class="text-secondary">No claims waiting.</li>
            @endforelse
        </ul>
    </section>
    <section class="mb-6 rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase text-muted">Today's pickups</h2>
        <ul class="mt-3 text-sm">
            @forelse ($data['pickups'] as $order)
                <li class="py-1"><a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a> · {{ $order->customer?->name }}</li>
            @empty
                <li class="text-secondary">No pickups scheduled today.</li>
            @endforelse
        </ul>
    </section>
    <section class="rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase text-muted">Outstanding balances</h2>
        <ul class="mt-3 text-sm">
            @forelse ($data['balances'] as $order)
                <li class="flex justify-between py-1"><a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a><span>GH₵ {{ $order->balanceDue() }}</span></li>
            @empty
                <li class="text-secondary">No balances.</li>
            @endforelse
        </ul>
    </section>
@endsection
