@extends('layouts.app')

@section('title', 'Choose an order · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
        <header>
            <a href="{{ route('payments.index') }}" class="text-sm text-secondary hover:text-primary">← Payments</a>
            <h1 class="mt-2 text-2xl font-semibold">Choose an order</h1>
            <p class="mt-1 text-sm text-secondary">Select the existing order receiving this payment. Deposits and later payments stay on the same order.</p>
        </header>

        <form method="get" class="flex flex-wrap gap-3">
            <input type="search" name="q" value="{{ request('q') }}" class="crm-input min-w-0 flex-1" placeholder="Search order reference, customer, or ID">
            <button class="btn btn-primary" type="submit">Search</button>
        </form>

        <section class="overflow-hidden rounded-xl border border-border bg-surface" aria-label="Orders with a balance due">
            @forelse ($orders as $order)
                <article class="flex flex-wrap items-center justify-between gap-4 border-b border-border px-4 py-4 last:border-b-0">
                    <div class="min-w-0">
                        <a class="font-medium text-primary hover:underline" href="{{ route('payments.record.order', $order) }}">{{ $order->reference ?: '#'.$order->id }}</a>
                        <p class="mt-1 truncate text-sm text-secondary">{{ $order->customer?->name ?: 'Customer' }} · {{ $order->job_type ?: 'Print job' }}</p>
                        <p class="mt-1 text-xs text-muted">{{ $order->branch?->name ?: 'Main shop' }} · <x-ui.status-badge :status="$order->status" /></p>
                    </div>
                    <div class="flex items-center gap-4">
                        <p class="text-right text-sm"><span class="block text-xs text-muted">Balance due</span><span class="font-medium tabular-nums">GH₵ {{ $order->balanceDue() }}</span></p>
                        <a class="btn btn-secondary" href="{{ route('payments.record.order', $order) }}">Select order</a>
                    </div>
                </article>
            @empty
                <p class="px-4 py-10 text-center text-sm text-secondary">No outstanding orders match this search.</p>
            @endforelse
        </section>

        @if ($orders->hasPages())
            <div>{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
