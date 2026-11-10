@extends('layouts.app')

@section('title', 'Orders — '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Orders</h1>
            <p class="mt-1 text-sm text-secondary">Inbox for print jobs in your shop.</p>
        </div>
        <a href="{{ route('orders.manual.create') }}" class="btn btn-primary">New walk-in order</a>
    </div>

    <form method="get" class="mb-4 flex flex-wrap gap-3">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search reference, name, phone" class="min-h-11 min-w-[16rem] rounded border border-border bg-page px-3 text-sm">
        <select name="status" class="min-h-11 rounded border border-border bg-page px-3 text-sm">
            <option value="">All statuses</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary" type="submit">Filter</button>
    </form>

    @if ($orders->isEmpty())
        <p class="rounded border border-border bg-surface p-6 text-sm text-secondary">No orders yet. Share your public order link or enter a walk-in.</p>
    @else
        <div class="overflow-x-auto rounded border border-border bg-surface">
            <table class="min-w-full text-sm">
                <thead class="border-b border-border text-left text-muted">
                    <tr>
                        <th class="px-3 py-3">Reference</th>
                        <th class="px-3 py-3">Customer</th>
                        <th class="px-3 py-3">Status</th>
                        <th class="px-3 py-3">Payment</th>
                        <th class="px-3 py-3">Next action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr class="border-t border-border hover:bg-page">
                            <td class="px-3 py-3">
                                <a class="font-medium text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                            </td>
                            <td class="px-3 py-3">{{ $order->customer?->name }}<div class="text-muted">{{ $order->customer?->phone }}</div></td>
                            <td class="px-3 py-3">{{ $order->status?->label() }}</td>
                            <td class="px-3 py-3">{{ ucfirst($order->payment_status) }}</td>
                            <td class="px-3 py-3 text-secondary">{{ $order->next_action }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
@endsection
