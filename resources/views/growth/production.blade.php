@extends('layouts.app')
@section('title', 'Production queue · '.config('app.name'))
@section('content')
    <h1 class="mb-6 text-2xl font-semibold">Production queue</h1>
    <ul class="divide-y divide-border rounded-xl border border-border bg-card text-sm">
        @forelse ($data['queue'] as $order)
            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <div>
                    <a class="font-medium text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                    <p class="text-secondary">{{ $order->customer?->name }} · {{ $order->status?->label() }}</p>
                </div>
                <span>{{ \App\Support\RelataDate::friendly($order->confirmed_deadline_at) }}</span>
            </li>
        @empty
            <li class="px-4 py-6 text-secondary">Queue is empty.</li>
        @endforelse
    </ul>
@endsection
