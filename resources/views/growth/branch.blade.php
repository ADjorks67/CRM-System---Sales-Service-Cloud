@extends('layouts.app')
@section('title', 'Branch dashboard · '.config('app.name'))
@section('content')
    <h1 class="mb-6 text-2xl font-semibold">Branch manager</h1>
    @foreach (['Open orders' => $data['open'], 'Due soon' => $data['due_soon'], 'Ready for collection' => $data['ready']] as $title => $orders)
        <section class="mb-6 rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">{{ $title }}</h2>
            <ul class="mt-3 divide-y divide-border text-sm">
                @forelse ($orders as $order)
                    <li class="flex justify-between py-2">
                        <a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                        <span>{{ $order->customer?->name }} · {{ $order->status?->label() }}</span>
                    </li>
                @empty
                    <li class="py-2 text-secondary">Nothing here.</li>
                @endforelse
            </ul>
        </section>
    @endforeach
@endsection
