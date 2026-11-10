@extends('layouts.app')

@section('title', 'Customers · '.config('app.name'))

@section('content')
    <h1 class="mb-4 text-2xl font-semibold">Customers</h1>
    <form method="get" class="mb-4 flex gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Name or phone" class="crm-input min-h-11">
        <button class="btn btn-primary" type="submit">Search</button>
    </form>
    <div class="overflow-x-auto rounded-xl border border-border bg-card">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-border text-left text-muted">
                    <th class="px-4 py-4">Customer</th>
                    <th class="px-4 py-4">Phone</th>
                    <th class="px-4 py-4">Last order</th>
                    <th class="px-4 py-4">Total spent</th>
                    <th class="px-4 py-4">Balance</th>
                    <th class="px-4 py-4">Orders</th>
                    <th class="px-4 py-4"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    @php
                        $initials = strtoupper(substr($customer->name, 0, 1));
                    @endphp
                    <tr class="border-t border-border transition hover:bg-surface">
                        <td class="px-4 py-4">
                            <div class="flex items-center gap-3">
                                <span class="flex size-10 items-center justify-center rounded-full bg-secondary/20 text-sm font-bold text-secondary">{{ $initials }}</span>
                                <a class="font-medium text-primary no-underline hover:underline" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                            </div>
                        </td>
                        <td class="px-4 py-4">{{ $customer->phone }}</td>
                        <td class="px-4 py-4">{{ $customer->last_order_at ? \App\Support\RelataDate::friendly($customer->last_order_at) : '—' }}</td>
                        <td class="px-4 py-4">{{ \App\Support\RelataLabels::money((float) ($customer->total_spent ?? 0)) }}</td>
                        <td class="px-4 py-4">
                            <span class="rounded-full border border-border px-2 py-0.5 text-xs">{{ \App\Support\RelataLabels::money((float) ($customer->balance_due ?? 0)) }}</span>
                        </td>
                        <td class="px-4 py-4">{{ $customer->print_orders_count }}</td>
                        <td class="px-4 py-4 text-right">
                            <a class="btn btn-secondary" href="{{ route('customers.show', $customer) }}">View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td class="px-4 py-8 text-secondary" colspan="7">No customers yet. Share your order link to get started.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $customers->links() }}</div>
@endsection
