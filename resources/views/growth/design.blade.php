@extends('layouts.app')
@section('title', 'Designer dashboard · '.config('app.name'))
@section('content')
    <h1 class="mb-6 text-2xl font-semibold">Designer</h1>
    <section class="mb-6 rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase text-muted">My jobs</h2>
        <ul class="mt-3 divide-y divide-border text-sm">
            @forelse ($data['jobs'] as $order)
                <li class="flex justify-between py-2">
                    <a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                    <span>{{ $order->status?->label() }} · {{ \App\Support\RelataDate::friendly($order->confirmed_deadline_at) }}</span>
                </li>
            @empty
                <li class="py-2 text-secondary">No design jobs assigned.</li>
            @endforelse
        </ul>
    </section>
    <section class="rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase text-muted">Proofs awaiting approval</h2>
        <ul class="mt-3 text-sm">
            @forelse ($data['awaiting_proof'] as $order)
                <li class="py-1"><a class="text-accent underline" href="{{ route('orders.show', $order) }}#proofs">{{ $order->reference }}</a></li>
            @empty
                <li class="text-secondary">No pending proofs.</li>
            @endforelse
        </ul>
    </section>
@endsection
