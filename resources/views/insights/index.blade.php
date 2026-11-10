@extends('layouts.app')

@php
    use App\Support\RelataLabels;
@endphp

@section('title', 'Insights · '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Owner only</p>
            <h1 class="text-2xl font-semibold text-primary">Insights</h1>
            <p class="mt-1 text-sm text-secondary">Numbers for {{ $insights['period_label'] }} in Africa/Accra time.</p>
        </div>
        <a class="btn btn-secondary" href="{{ route('insights.weekly') }}" target="_blank">Weekly summary (print)</a>
    </div>

    <form method="get" class="mb-6 flex flex-wrap items-end gap-3">
        <div>
            <label class="form-label" for="period">Period</label>
            <select id="period" name="period" class="crm-input">
                <option value="today" @selected($period === 'today')>Today</option>
                <option value="week" @selected($period === 'week')>This week</option>
                <option value="month" @selected($period === 'month')>This month</option>
                <option value="custom" @selected($period === 'custom')>Custom range</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="from">From</label>
            <input id="from" type="date" name="from" class="crm-input" value="{{ request('from') }}">
        </div>
        <div>
            <label class="form-label" for="to">To</label>
            <input id="to" type="date" name="to" class="crm-input" value="{{ request('to') }}">
        </div>
        <button class="btn btn-primary" type="submit">Apply</button>
        @if ($hasGrowth ?? false)
            <a class="btn btn-secondary" href="{{ route('growth.exports.orders') }}">Export orders CSV</a>
            <a class="btn btn-secondary" href="{{ route('growth.dashboard') }}">Growth dashboard</a>
        @endif
    </form>

    @if (($hasGrowth ?? false))
        <section class="mb-6 rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">Saved report presets</h2>
            <form method="post" action="{{ route('growth.report-presets.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <input type="hidden" name="report_key" value="insights">
                <input type="hidden" name="filters[period]" value="{{ $period }}">
                <input type="hidden" name="filters[from]" value="{{ request('from') }}">
                <input type="hidden" name="filters[to]" value="{{ request('to') }}">
                <div>
                    <label class="form-label" for="preset_name">Preset name</label>
                    <input id="preset_name" name="name" required class="crm-input" placeholder="e.g. This month">
                </div>
                <button class="btn btn-secondary" type="submit">Save current filters</button>
            </form>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse ($savedPresets as $preset)
                    <li class="flex flex-wrap items-center justify-between gap-2">
                        <a class="text-accent underline" href="{{ route('insights.index', $preset->filters ?? []) }}">{{ $preset->name }}</a>
                        <form method="post" action="{{ route('growth.report-presets.destroy', $preset) }}">@csrf @method('DELETE')<button class="btn" type="submit">Delete</button></form>
                    </li>
                @empty
                    <li class="text-secondary">No presets yet.</li>
                @endforelse
            </ul>
        </section>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ([
            ['Orders received', $insights['orders_received'], route('orders.index')],
            ['Orders completed', $insights['orders_completed'], route('orders.index', ['status' => 'completed'])],
            ['Money collected', RelataLabels::money($insights['money_collected']), route('orders.index')],
            ['Quoted value', RelataLabels::money($insights['quoted_value']), route('orders.index')],
            ['Outstanding', RelataLabels::money($insights['outstanding']), route('orders.index', ['filter' => 'outstanding'])],
            ['Average order value', RelataLabels::money($insights['average_order_value']), route('orders.index')],
            ['On time', $insights['on_time_rate'] === null ? '—' : $insights['on_time_rate'].'%', route('orders.index')],
        ] as [$label, $value, $href])
            <a href="{{ $href }}" class="block rounded-xl border border-border bg-card p-5 no-underline transition hover:border-accent">
                <p class="text-sm text-muted">{{ $label }}</p>
                <p class="mt-2 text-3xl font-semibold text-primary">{{ $value }}</p>
            </a>
        @endforeach
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">By job type</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse ($insights['by_job_type'] as $type => $count)
                    <li class="flex justify-between gap-3">
                        <span>{{ RelataLabels::label('job_type', $type) }}</span>
                        <span class="font-medium">{{ $count }}</span>
                    </li>
                    <li aria-hidden="true">
                        <div class="h-2 rounded bg-surface">
                            <div class="h-2 rounded bg-accent" style="width: {{ min(100, ($count / max(1, $insights['orders_received'])) * 100) }}%"></div>
                        </div>
                    </li>
                @empty
                    <li class="text-secondary">No orders in this period.</li>
                @endforelse
            </ul>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">By payment method</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse ($insights['by_payment_method'] as $method => $count)
                    <li class="flex justify-between gap-3">
                        <span>{{ ucfirst(str_replace('_', ' ', $method)) }}</span>
                        <span class="font-medium">{{ $count }}</span>
                    </li>
                @empty
                    <li class="text-secondary">No confirmed payments in this period.</li>
                @endforelse
            </ul>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">Busiest days</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse ($insights['busiest_days'] as $day => $count)
                    <li class="flex justify-between gap-3"><span>{{ $day }}</span><span>{{ $count }}</span></li>
                @empty
                    <li class="text-secondary">No data yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">Top customers</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse ($insights['top_customers'] as $customer)
                    <li class="flex justify-between gap-3">
                        <a class="text-accent no-underline hover:underline" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                        <span>{{ $customer->print_orders_count }} orders</span>
                    </li>
                @empty
                    <li class="text-secondary">No customers in this period.</li>
                @endforelse
            </ul>
        </section>
    </div>

    @if ($showBranches)
        <section class="mt-8 rounded-xl border border-border bg-card p-5">
            <h2 class="text-sm font-semibold uppercase text-muted">Branch comparison</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @foreach ($insights['branch_comparison'] as $row)
                    <li class="flex justify-between gap-3">
                        <span>{{ $row->branch?->name ?? 'Unassigned' }}</span>
                        <span>{{ $row->orders_count }} orders · {{ RelataLabels::money((float) $row->quoted_sum) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
