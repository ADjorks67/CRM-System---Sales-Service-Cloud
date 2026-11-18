@extends('layouts.app')

@section('title', 'Today · '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Today</p>
            <h1 class="text-2xl font-semibold text-text">What needs attention</h1>
            <p class="mt-1 text-sm text-secondary">Orders due, waiting, ready, and balances — for your shop only.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a class="btn btn-primary" href="{{ route('orders.manual.create') }}">New order</a>
            <p class="rounded-full border border-border px-3 py-1 text-sm" data-today-new-count>
                {{ $newRequestCount }} new request{{ $newRequestCount === 1 ? '' : 's' }}
            </p>
        </div>
    </div>

    @if (! empty($checklist) && (! $checklist['order_link'] || ! $checklist['hours'] || ! $checklist['payment'] || empty($checklist['prices'])))
        <section class="mb-6 rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">Finish setup</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li>{{ $checklist['order_link'] ? '✓' : '○' }} Public order link
                    @if ($orderUrl) — <a class="text-accent underline break-all" href="{{ $orderUrl }}">{{ $orderUrl }}</a> @endif
                </li>
                <li>{{ $checklist['hours'] ? '✓' : '○' }} Opening hours — <a class="text-accent underline" href="{{ route('shop.settings.edit') }}">Settings</a></li>
                <li>{{ $checklist['payment'] ? '✓' : '○' }} MoMo payment details — <a class="text-accent underline" href="{{ route('shop.settings.edit') }}">Settings</a></li>
                <li>{{ ! empty($checklist['prices']) ? '✓' : '○' }} Price list — <a class="text-accent underline" href="{{ route('price-list.edit') }}">Prices</a></li>
                @if ($orderUrl)
                    <li>○ Printable QR poster — <a class="text-accent underline" href="{{ route('shop.qr-poster') }}" target="_blank" rel="noopener">Open poster</a></li>
                @endif
            </ul>
        </section>
    @endif

    @php
        $cards = [
            ['Due today', $dueToday->count(), route('orders.index', ['filter' => 'due_today']), 'calendar', 'No orders due today. Share your order link to get more.'],
            ['Overdue', $overdue->count(), route('orders.index', ['filter' => 'overdue']), 'cases', 'Nothing overdue. Keep confirming pickup times.'],
            ['Upcoming 7 days', $upcoming->count(), route('orders.index', ['filter' => 'upcoming']), 'tasks', 'No upcoming deadlines in the next week.'],
            ['Awaiting customer', $awaitingCustomer->count(), route('orders.index', ['filter' => 'awaiting_customer']), 'contacts', 'No orders waiting on the customer.'],
            ['Ready for collection', $ready->count(), route('orders.index', ['filter' => 'ready']), 'opportunities', 'Nothing ready for collection yet.'],
            ['Outstanding balances', $outstanding->count(), route('orders.index', ['filter' => 'outstanding']), 'dashboards', 'No outstanding balances. Record payments as they come in.'],
        ];
    @endphp

    <div class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as [$title, $count, $href, $icon, $empty])
            <a href="{{ $href }}" class="block rounded-xl border border-border bg-card p-5 no-underline transition hover:border-accent">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-muted">{{ $title }}</p>
                        <p class="mt-2 text-4xl font-semibold text-primary">{{ $count }}</p>
                    </div>
                    <span class="rounded-lg bg-surface p-2 text-accent"><x-icon :name="$icon" :size="20" /></span>
                </div>
                @if ($count === 0)
                    <p class="mt-3 text-sm text-secondary">{{ $empty }}</p>
                @else
                    <p class="mt-3 text-sm text-accent">Open filtered list</p>
                @endif
            </a>
        @endforeach
    </div>

    <dl class="payment-summary mb-6">
        <div class="payment-summary__item">
            <dt>Quoted value</dt>
            <dd>GH₵ {{ number_format((float) ($money['quoted'] ?? 0), 2) }}</dd>
        </div>
        <div class="payment-summary__item">
            <dt>Amount received</dt>
            <dd>GH₵ {{ number_format((float) ($money['received'] ?? 0), 2) }}</dd>
        </div>
        <div class="payment-summary__item">
            <dt>Outstanding</dt>
            <dd>GH₵ {{ number_format((float) ($money['outstanding'] ?? 0), 2) }}</dd>
        </div>
    </dl>

    <section class="mb-6 rounded-[var(--radius-md)] border border-border bg-card p-5 shadow-[var(--shadow-1)]">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">Follow-up reminders</h2>
        @if (($reminders ?? collect())->isEmpty())
            <p class="mt-4 text-sm text-secondary">No reminders due. Add them from a customer profile.</p>
        @else
            <ul class="mt-4 divide-y divide-border">
                @foreach ($reminders as $reminder)
                    <li class="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
                        <div>
                            <p class="font-medium text-text">
                                @if ($reminder->customer)
                                    <a class="text-accent underline" href="{{ route('customers.show', $reminder->customer) }}">{{ $reminder->customer->name }}</a>
                                @else
                                    Customer
                                @endif
                            </p>
                            <p class="text-secondary">{{ $reminder->message }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-secondary">{{ $reminder->due_at ? \App\Support\RelataDate::friendly($reminder->due_at) : 'Due soon' }}</span>
                            <form method="post" action="{{ route('customers.reminders.complete', $reminder) }}">
                                @csrf
                                <button class="btn btn-secondary" type="submit">Done</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @php
        $sections = [
            ['Due today', $dueToday, 'No orders due today. Share your order link to get more.'],
            ['Overdue', $overdue, 'Nothing overdue.'],
            ['Upcoming (7 days)', $upcoming, 'No upcoming deadlines.'],
            ['Awaiting customer', $awaitingCustomer, 'No orders waiting on the customer.'],
            ['In production', $inProduction ?? collect(), 'Nothing in production.'],
            ['Ready for collection', $ready, 'Nothing ready for collection.'],
            ['Outstanding balances', $outstanding, 'No quoted balances outstanding.'],
            ['Recent orders', $recent ?? collect(), 'No orders yet. Share your order link to get started.'],
        ];
    @endphp

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($sections as [$title, $orders, $empty])
            <section class="rounded-[var(--radius-md)] border border-border bg-card p-5 shadow-[var(--shadow-1)]">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ $title }}</h2>
                @if ($orders->isEmpty())
                    <p class="mt-4 text-sm text-secondary">{{ $empty }}</p>
                @else
                    <ul class="mt-4 divide-y divide-border">
                        @foreach ($orders as $order)
                            <li class="flex items-start justify-between gap-3 py-3 text-sm">
                                <div>
                                    <p class="font-medium text-text">
                                        <a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                                        · {{ $order->customer?->name }}
                                    </p>
                                    <p class="text-secondary">
                                        <span class="rounded-full border border-border px-2 py-0.5 text-xs">{{ $order->status?->label() }}</span>
                                        · {{ \App\Support\RelataLabels::label('job_type', $order->job_type) }}
                                    </p>
                                </div>
                                <div class="text-right text-secondary">
                                    @if ($title === 'Outstanding balances')
                                        <p>GH₵ {{ $order->balanceDue() }}</p>
                                    @else
                                        <p>{{ \App\Support\RelataDate::friendly($order->confirmed_deadline_at ?? $order->requested_deadline_at) }}</p>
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
    const el = document.querySelector('[data-today-new-count]');
    if (!el) return;
    const url = @json(route('today.poll'));
    let timer = null;

    const poll = async () => {
        if (document.hidden) return;
        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (typeof data.new_request_count === 'number') {
                el.textContent = data.new_request_count + ' new request' + (data.new_request_count === 1 ? '' : 's');
            }
        } catch (e) {}
    };

    const start = () => {
        if (timer) return;
        timer = setInterval(poll, 10000);
    };
    const stop = () => {
        if (!timer) return;
        clearInterval(timer);
        timer = null;
    };

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stop();
        else {
            poll();
            start();
        }
    });

    start();
})();
</script>
@endpush
