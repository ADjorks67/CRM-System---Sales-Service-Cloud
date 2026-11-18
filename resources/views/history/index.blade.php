@extends('layouts.app')

@section('title', 'History · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-6xl space-y-5">
        <header>
            <h1 class="text-2xl font-semibold">Customer history</h1>
            <p class="mt-1 text-sm text-secondary">Find customers by their completed printing jobs.</p>
        </header>

        <form method="get" class="flex flex-wrap gap-3">
            <input type="search" name="q" value="{{ request('q') }}" class="crm-input min-w-0 flex-1 sm:max-w-md" placeholder="Search customer name or phone">
            <button class="btn btn-primary" type="submit">Search</button>
        </form>

        <section class="overflow-hidden rounded-xl border border-border bg-surface" aria-label="Customers with completed orders">
            @forelse ($customers as $customer)
                <a href="{{ route('history.show', $customer) }}" class="grid gap-2 border-b border-border px-4 py-4 transition hover:bg-page/60 last:border-b-0 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto] sm:items-center">
                    <span class="min-w-0">
                        <span class="block truncate font-medium text-primary">{{ $customer->name ?: 'Customer' }}</span>
                        <span class="text-xs text-muted">Customer #{{ $customer->id }}</span>
                    </span>
                    <span class="text-sm text-secondary">{{ $customer->phone ?: 'No phone provided' }}</span>
                    <span class="text-sm font-medium text-primary">{{ $customer->completed_orders_count }} {{ \Illuminate\Support\Str::plural('completed order', $customer->completed_orders_count) }} <span aria-hidden="true">→</span></span>
                </a>
            @empty
                <p class="px-4 py-10 text-center text-sm text-secondary">Completed customer orders will appear here.</p>
            @endforelse
        </section>

        @if ($customers->hasPages())
            <div>{{ $customers->links() }}</div>
        @endif
    </div>
@endsection
