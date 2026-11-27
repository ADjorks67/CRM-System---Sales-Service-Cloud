@extends('layouts.app')

@section('title', 'Today · '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Today</p>
            <h1 class="text-2xl font-semibold text-text">What needs attention</h1>
            <p class="mt-1 text-sm text-secondary">Orders due, waiting, ready, and balances — for your shop only.</p>
        </div>
        <a class="btn btn-primary btn-new-order" href="{{ route('orders.manual.create') }}">New order</a>
    </div>

    @if ($setupCompletedCount < $setupTotalCount)
        <section class="mb-6 rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">Finish setup · {{ $setupCompletedCount }} of {{ $setupTotalCount }} done</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li>{{ $checklist['order_link'] ? '✓' : '○' }} Public order link
                    @if ($orderUrl) — <a class="text-accent underline break-all" href="{{ $orderUrl }}">{{ $orderUrl }}</a> @endif
                </li>
                <li>{{ $checklist['hours'] ? '✓' : '○' }} Opening hours — <a class="text-accent underline" href="{{ route('shop.settings.edit') }}">Settings</a></li>
                <li>{{ $checklist['payment'] ? '✓' : '○' }} MoMo payment details — <a class="text-accent underline" href="{{ route('shop.settings.edit') }}">Settings</a></li>
                <li>{{ $checklist['prices'] ? '✓' : '○' }} Price list — <a class="text-accent underline" href="{{ route('price-list.edit') }}">Prices</a></li>
                <li>{{ $checklist['poster'] ? '✓' : '○' }} Printable QR poster
                    @if ($orderUrl) — <a class="text-accent underline" href="{{ route('shop.qr-poster') }}" target="_blank" rel="noopener">Open poster</a> @endif
                </li>
            </ul>
        </section>
    @endif

    @php
        $cards = [
            ['New orders', $newRequestCount, route('orders.index', ['filter' => 'new']), 'file-text', 'yellow'],
            ['Overdue', $overdue, route('orders.index', ['filter' => 'overdue']), 'cases', 'danger'],
            ['Due today', $dueToday, route('orders.index', ['filter' => 'due_today']), 'calendar', 'warning'],
            ['Upcoming', $upcoming, route('orders.index', ['filter' => 'upcoming']), 'tasks', 'neutral'],
            ['Awaiting customer', $awaitingCustomer, route('orders.index', ['filter' => 'awaiting_customer']), 'contacts', 'warning'],
            ['In production', $inProduction, route('orders.index', ['filter' => 'in_production']), 'package', 'brown'],
            ['Ready', $ready, route('orders.index', ['filter' => 'ready']), 'opportunities', 'success'],
            ['Outstanding balances', $outstandingCount, route('payments.record.orders'), 'dashboards', 'danger-if-positive'],
        ];
        $allCountsAreZero = collect($cards)->every(fn ($card) => $card[1] === 0);
    @endphp

    @if ($allCountsAreZero)
        <p class="mb-4 text-sm text-secondary">All clear: nothing needs attention right now</p>
    @endif

    <div class="mb-8 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as [$title, $count, $href, $icon, $tone])
            @php
                $iconTone = match ($tone) {
                    'yellow' => 'bg-accent-butter/15 text-butter-ink',
                    'danger' => 'bg-error/10 text-error',
                    'warning' => 'bg-warning/10 text-warning',
                    'brown' => 'bg-brown/10 text-brown',
                    'success' => 'bg-success/10 text-success',
                    'danger-if-positive' => $count > 0 ? 'bg-error/10 text-error' : 'bg-surface-raised text-secondary',
                    default => 'bg-surface-raised text-secondary',
                };
                $countTone = $count > 0 ? match ($tone) {
                    'yellow' => 'text-butter-ink',
                    'danger', 'danger-if-positive' => 'text-error',
                    'warning' => 'text-warning',
                    'brown' => 'text-brown',
                    'success' => 'text-success',
                    default => 'text-primary',
                } : 'text-primary';
            @endphp
            <a href="{{ $href }}" aria-label="{{ $title }}: {{ $count }}. Open matching list" class="block rounded-xl border border-border bg-card p-4 no-underline transition hover:border-accent focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm text-muted">{{ $title }}</p>
                        <p class="mt-1 text-3xl font-semibold {{ $countTone }}">{{ $count }}</p>
                    </div>
                    <span class="rounded-lg p-2 {{ $iconTone }}"><x-icon :name="$icon" :size="20" /></span>
                </div>
            </a>
        @endforeach
    </div>

    <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-muted">Payment totals · all time</h2>
    <dl class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="payment-summary__item">
            <dt>Quoted</dt>
            <dd>GH₵ {{ number_format((float) ($money['quoted'] ?? 0), 2) }}</dd>
        </div>
        <div class="payment-summary__item">
            <dt>Received</dt>
            <dd>GH₵ {{ number_format((float) ($money['received'] ?? 0), 2) }}</dd>
        </div>
        <div class="payment-summary__item">
            <dt>Outstanding</dt>
            <dd>GH₵ {{ number_format((float) ($money['outstanding'] ?? 0), 2) }}</dd>
        </div>
    </dl>

    <section class="mb-6 rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">Follow-up reminders</h2>
        @if (($reminders ?? collect())->isEmpty())
            <p class="mt-3 text-sm text-secondary">No reminders due. Add them from a customer profile.</p>
        @else
            <ul class="mt-3 divide-y divide-border">
                @foreach ($reminders as $reminder)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div><a class="font-medium underline" href="{{ route('customers.show', $reminder->customer) }}">{{ $reminder->customer?->name ?: 'Customer' }}</a><p class="text-secondary">{{ $reminder->message }}</p></div>
                        <div class="flex items-center gap-2"><span class="text-secondary">{{ $reminder->due_at ? \App\Support\RelataDate::friendly($reminder->due_at) : 'Due soon' }}</span><form method="post" action="{{ route('customers.reminders.complete', $reminder) }}">@csrf<button class="btn btn-secondary" type="submit">Done</button></form></div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
