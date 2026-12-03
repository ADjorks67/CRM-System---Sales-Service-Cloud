@extends('layouts.app')

@section('title', 'Customers · '.config('app.name'))

@section('content')
    <header class="mb-4">
        <h1 class="text-2xl font-semibold">Customers</h1>
        <p class="mt-1 text-sm text-secondary">Your address book for everyone who has contacted or ordered from the shop.</p>
    </header>
    <form method="get" class="mb-4 flex gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Name, phone, or email" class="crm-input min-h-11">
        <button class="btn btn-primary" type="submit">Search</button>
    </form>
    <div class="overflow-x-auto rounded-xl border border-border bg-card">
        <table class="crm-table-cards min-w-full text-sm">
            <thead>
                <tr class="border-b border-border text-left text-muted">
                    <th class="px-4 py-4">Name</th>
                    <th class="px-4 py-4">Phone</th>
                    <th class="px-4 py-4">Open orders</th>
                    <th class="px-4 py-4">Last order date</th>
                    <th class="px-4 py-4">Balance owed</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr class="border-t border-border transition hover:bg-surface">
                        <td class="px-4 py-4" data-label="Name">
                            <a class="font-medium text-primary underline" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                            <span class="ml-2 text-xs text-muted">#{{ $customer->id }}</span>
                        </td>
                        <td class="px-4 py-4" data-label="Phone">{{ $customer->phone }}</td>
                        <td class="px-4 py-4" data-label="Open orders">{{ $customer->open_orders_count }}</td>
                        <td class="px-4 py-4" data-label="Last order">{{ $customer->last_order_at ? \App\Support\RelataDate::friendly($customer->last_order_at) : '—' }}</td>
                        <td class="px-4 py-4" data-label="Balance owed">
                            <span class="rounded-full border border-border px-2 py-0.5 text-xs">{{ \App\Support\RelataLabels::money((float) ($customer->balance_due ?? 0)) }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td class="px-4 py-8 text-secondary" colspan="5">No customers yet. Share your order link to get started.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $customers->links() }}</div>
@endsection
