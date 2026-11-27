@extends('layouts.app')

@section('title', 'History · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-6xl space-y-5">
        <header>
            <h1 class="text-2xl font-semibold">History</h1>
            <p class="mt-1 text-sm text-secondary">Browse completed printing jobs by customer.</p>
        </header>

        <form method="get" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(16rem,1fr)_12rem_12rem_auto_auto]">
            @if (request()->filled('customer_id'))
                <input type="hidden" name="customer_id" value="{{ request('customer_id') }}">
            @endif
            <input type="search" name="q" value="{{ request('q') }}" class="crm-input min-w-0" placeholder="Customer, phone, reference, or job type" aria-label="Search completed orders">
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="crm-input" aria-label="Completed from">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="crm-input" aria-label="Completed through">
            <button class="btn btn-primary" type="submit">Search</button>
            @if (request()->filled('q') || request()->filled('date_from') || request()->filled('date_to') || request()->filled('customer_id'))
                <a class="btn btn-secondary" href="{{ route('history.index') }}">Clear filters</a>
            @endif
        </form>

        <section class="overflow-hidden rounded-xl border border-border bg-surface" aria-label="Customers with completed jobs">
            @forelse ($customers as $customer)
                <a href="{{ route('history.show', $customer) }}" class="grid gap-2 border-b border-border px-4 py-4 transition hover:bg-page/60 last:border-b-0 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto] sm:items-center">
                    <span class="min-w-0">
                        <span class="block truncate font-medium text-primary">{{ $customer->name ?: 'Customer' }}</span>
                        <span class="text-xs text-muted">{{ $customer->email ?: 'Customer #'.$customer->id }}</span>
                        @if ($customer->latest_completed_reference)
                            <span class="block truncate text-xs text-secondary">Latest: {{ $customer->latest_completed_reference }}</span>
                        @endif
                    </span>
                    <span class="text-sm text-secondary">{{ $customer->phone ?: 'No phone provided' }}</span>
                    <span class="text-sm font-medium text-primary">
                        {{ $customer->completed_orders_count }} {{ \Illuminate\Support\Str::plural('completed job', $customer->completed_orders_count) }}
                        <span aria-hidden="true">→</span>
                    </span>
                </a>
            @empty
                <div class="p-4">
                    <x-ui.empty-state title="No completed jobs found" description="Completed orders will appear here. Try a different search or date range.">
                        @if (request()->filled('q') || request()->filled('date_from') || request()->filled('date_to') || request()->filled('customer_id'))
                            <a class="btn btn-secondary" href="{{ route('history.index') }}">Clear filters</a>
                        @endif
                    </x-ui.empty-state>
                </div>
            @endforelse
        </section>

        @if ($customers->hasPages())
            <div>{{ $customers->links() }}</div>
        @endif
    </div>
@endsection
