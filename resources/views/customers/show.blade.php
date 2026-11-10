@extends('layouts.app')

@section('title', $customer->name.' — '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ $customer->name }}</h1>
            <p class="text-sm text-secondary">{{ $customer->phone }} @if($customer->email)· {{ $customer->email }}@endif</p>
        </div>
        <form method="post" action="{{ route('customers.order-again', $customer) }}">@csrf<button class="btn btn-primary" type="submit">Order again</button></form>
    </div>

    @php
        $wa = app(\App\Services\Messaging\WhatsAppLinkBuilder::class);
        $latest = $customer->printOrders->first();
        $shopPhone = auth()->user()->company?->phone ?? auth()->user()->company?->settings['momo_number'] ?? '';
    @endphp
    @if ($latest && $shopPhone)
        <p class="mb-4"><a class="btn" href="{{ $wa->forOrder($latest, $shopPhone) }}" target="_blank" rel="noopener">Prepared WhatsApp message</a></p>
    @endif

    <h2 class="mb-2 text-sm font-semibold uppercase text-muted">Order history</h2>
    <ul class="rounded border border-border bg-surface divide-y divide-border">
        @foreach ($customer->printOrders as $order)
            <li class="flex justify-between px-4 py-3 text-sm">
                <a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                <span>{{ $order->status?->label() }}</span>
            </li>
        @endforeach
    </ul>
@endsection
