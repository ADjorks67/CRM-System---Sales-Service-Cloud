@extends('layouts.app')

@section('title', 'Orders — '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Orders</h1>
            <p class="mt-1 text-sm text-secondary">Inbox for print jobs in your shop.</p>
        </div>
        <a href="{{ route('orders.manual.create') }}" class="btn btn-primary btn-new-order">New walk-in order</a>
    </div>

    <nav class="mb-5 flex gap-2 overflow-x-auto border-b border-border" aria-label="Order workflows">
        @foreach ($workflows as $key => $label)
            <a
                href="{{ route('orders.index', array_merge(request()->except(['page', 'workflow']), ['workflow' => $key])) }}"
                @class([
                    'shrink-0 border-b-2 px-3 py-3 text-sm font-medium',
                    'border-accent text-primary' => $workflow === $key,
                    'border-transparent text-secondary hover:text-primary' => $workflow !== $key,
                ])
                @if ($workflow === $key) aria-current="page" @endif
            >{{ $label }} <span class="ml-1 text-xs text-muted">{{ $workflowCounts[$key] ?? 0 }}</span></a>
        @endforeach
    </nav>

    <form method="get" class="mb-4 flex flex-wrap gap-3">
        <input type="hidden" name="workflow" value="{{ $workflow }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search reference, customer, phone or job details" class="min-h-11 w-full min-w-0 rounded border border-border bg-page px-3 text-sm sm:w-auto sm:min-w-[16rem]">
        <select name="status" class="min-h-11 w-full rounded border border-border bg-page px-3 text-sm sm:w-auto">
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
            <table class="crm-table-cards min-w-full text-sm">
                <thead class="border-b border-border text-left text-muted">
                    <tr>
                        <th class="px-3 py-3">Reference</th>
                        <th class="px-3 py-3">Customer</th>
                        <th class="px-3 py-3">Job</th>
                        <th class="px-3 py-3">Status</th>
                        <th class="px-3 py-3">Payment</th>
                        <th class="px-3 py-3">Next action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr class="border-t border-border hover:bg-page">
                            <td class="px-3 py-3" data-label="Reference">
                                <a class="font-medium text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                            </td>
                            <td class="px-3 py-3" data-label="Customer">
                                {{ $order->customer?->name }}
                                @if ($order->customer)
                                    <div class="text-xs text-muted">
                                        <a class="hover:text-primary hover:underline" href="{{ route('customers.show', $order->customer) }}">Customer #{{ $order->customer->id }}</a>
                                    </div>
                                @endif
                                <div class="text-muted">{{ $order->customer?->phone }}</div>
                            </td>
                            <td class="px-3 py-3" data-label="Job">
                                <div class="font-medium">{{ $order->job_type_name }}</div>
                                <div class="max-w-[16rem] truncate text-xs text-muted" title="{{ $order->spec_summary }}">{{ $order->spec_summary }}</div>
                            </td>
                            <td class="px-3 py-3" data-label="Status"><x-ui.status-badge :status="$order->status" /></td>
                            <td class="px-3 py-3" data-label="Payment"><x-ui.status-badge :status="$order->payment_status" kind="payment">{{ ucfirst($order->payment_status) }}</x-ui.status-badge></td>
                            <td class="px-3 py-3 text-secondary" data-label="Next action">{{ $order->next_action }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
@endsection
