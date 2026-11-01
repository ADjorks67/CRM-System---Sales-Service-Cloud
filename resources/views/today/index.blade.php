@extends('layouts.app')

@section('title', 'Today — '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Today</p>
            <h1 class="text-2xl font-semibold text-text">What needs attention</h1>
            <p class="mt-1 text-sm text-secondary">Orders due, waiting, ready, and balances — for your shop only.</p>
        </div>
        <p class="rounded-full border border-border px-3 py-1 text-sm" data-today-new-count>
            {{ $newRequestCount }} new request{{ $newRequestCount === 1 ? '' : 's' }}
        </p>
    </div>

    @php
        $sections = [
            ['Due today', $dueToday, 'No orders due today.'],
            ['Overdue', $overdue, 'Nothing overdue.'],
            ['Upcoming (7 days)', $upcoming, 'No upcoming deadlines.'],
            ['Awaiting customer', $awaitingCustomer, 'No orders waiting on the customer.'],
            ['Ready for collection', $ready, 'Nothing ready for collection.'],
            ['Outstanding balances', $outstanding, 'No quoted balances outstanding.'],
        ];
    @endphp

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($sections as [$title, $orders, $empty])
            <section class="rounded-[var(--radius-md)] border border-border bg-surface p-5 shadow-[var(--shadow-1)]">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ $title }}</h2>
                @if ($orders->isEmpty())
                    <p class="mt-4 text-sm text-secondary">{{ $empty }}</p>
                @else
                    <ul class="mt-4 divide-y divide-border">
                        @foreach ($orders as $order)
                            <li class="flex items-start justify-between gap-3 py-3 text-sm">
                                <div>
                                    <p class="font-medium text-text">{{ $order->reference }} · {{ $order->customer?->name }}</p>
                                    <p class="text-secondary">{{ str_replace('_', ' ', $order->job_type) }} · {{ $order->status?->label() }}</p>
                                </div>
                                <div class="text-right text-secondary">
                                    @if ($title === 'Outstanding balances')
                                        <p>GH₵ {{ $order->balanceDue() }}</p>
                                    @else
                                        <p>{{ ($order->confirmed_deadline_at ?? $order->requested_deadline_at)?->timezone('Africa/Accra')->format('j M g:ia') }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const badge = document.querySelector('[data-today-new-count]');
    if (! badge) return;

    let since = new Date().toISOString();
    let timer = null;

    const poll = async () => {
        if (document.hidden) return;
        try {
            const url = new URL(@json(route('today.poll')), window.location.origin);
            url.searchParams.set('since', since);
            const res = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            if (! res.ok) return;
            const data = await res.json();
            since = data.generated_at || since;
            if (typeof data.new_request_count === 'number') {
                const n = data.new_request_count;
                badge.textContent = `${n} new request${n === 1 ? '' : 's'}`;
            }
        } catch (e) {
            // Keep the dashboard usable if polling fails.
        }
    };

    const start = () => {
        stop();
        timer = window.setInterval(poll, 10000);
    };
    const stop = () => {
        if (timer) window.clearInterval(timer);
        timer = null;
    };

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stop();
        else start();
    });

    start();
})();
</script>
@endpush
