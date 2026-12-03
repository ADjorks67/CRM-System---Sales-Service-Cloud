@extends('layouts.app')

@php
    use App\Enums\PaymentMethod;
    use App\Support\RelataLabels;

    $jobTypes = $insights['by_job_type'];
    $paymentMethods = $insights['by_payment_method'];
    $jobTypeMax = max(1, (int) $jobTypes->max());
    $paymentMethodMax = max(1, (int) $paymentMethods->max());
    $paymentMethodTotal = max(1, (int) $paymentMethods->sum());
    $paymentMethodChart = [
        'labels' => $paymentMethods->keys()->map(fn ($method) => PaymentMethod::tryFrom($method)?->label() ?? ucfirst(str_replace('_', ' ', $method)))->values(),
        'values' => $paymentMethods->values()->values(),
        'label' => 'Payment entries',
    ];
    $ordersTrendChart = [
        'labels' => $insights['orders_trend']['labels'],
        'datasets' => [
            [
                'label' => 'Received',
                'data' => $insights['orders_trend']['received'],
                'tone' => 'primary',
            ],
            [
                'label' => 'Completed',
                'data' => $insights['orders_trend']['completed'],
                'tone' => 'success',
            ],
        ],
        'options' => [
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                    'align' => 'start',
                    'labels' => ['boxWidth' => 10, 'boxHeight' => 10, 'padding' => 12],
                ],
            ],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
        ],
    ];
    $busiestDayMax = max(1, (int) $insights['busiest_days']->max());
    $topCustomerOrderMax = max(1, (int) ($insights['top_customers']->first()?->print_orders_count ?? 0));
    $branchOrderMax = max(1, (int) collect($insights['branch_comparison'] ?? [])->max('orders_count'));
    $primaryMetrics = [
        ['Orders received', $insights['orders_received'], 'package', route('orders.index'), 'Orders placed in this period.'],
        ['Orders completed', $insights['orders_completed'], 'tasks', route('orders.index', ['status' => 'completed']), 'Received in this period and now complete.'],
        ['Money collected', RelataLabels::money($insights['money_collected']), 'credit-card', route('orders.index'), 'Recorded and confirmed payments.'],
        ['Outstanding', RelataLabels::money($insights['outstanding']), 'receipt', route('orders.index', ['filter' => 'outstanding']), 'Remaining balance on period orders.'],
    ];
    $supportingMetrics = [
        ['Quoted value', RelataLabels::money($insights['quoted_value']), 'file-text', route('orders.index'), 'Quoted value of period orders.'],
        ['Average order value', RelataLabels::money($insights['average_order_value']), 'reports', route('orders.index'), 'Quoted value per order received.'],
        ['On time', $insights['on_time_rate'] === null ? '—' : $insights['on_time_rate'].'%', 'calendar', route('orders.index'), $insights['on_time_rate'] === null ? 'No eligible completed orders.' : 'Completed orders with confirmed deadlines.'],
    ];
@endphp

@section('title', 'Insights · '.config('app.name'))

@section('content')
    <div class="insights-page space-y-6 sm:space-y-8">
        <header class="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold text-primary sm:text-3xl">Insights</h1>
                <p class="mt-1.5 text-sm text-secondary">Shop performance for {{ strtolower($insights['period_label']) }} <span class="text-muted">· Africa/Accra time</span></p>
            </div>
            <a class="btn btn-secondary w-full shrink-0 sm:w-auto" href="{{ route('insights.weekly') }}" target="_blank" rel="noopener">
                <x-icon name="file-text" :size="16" />
                Weekly summary
            </a>
        </header>

        @if (($insights['unassigned_orders'] ?? 0) > 0 || ($insights['unassigned_payments'] ?? 0) > 0)
            <p class="rounded-xl border border-border bg-surface px-4 py-3 text-sm text-secondary">
                Unassigned: {{ $insights['unassigned_orders'] }} {{ $insights['unassigned_orders'] === 1 ? 'order' : 'orders' }} and {{ $insights['unassigned_payments'] }} {{ $insights['unassigned_payments'] === 1 ? 'payment' : 'payments' }} have a missing or invalid branch and are excluded from these totals.
            </p>
        @endif

        <section class="insights-filter-panel rounded-2xl border border-border bg-card p-4 sm:p-5" aria-label="Filter insights">
            <form method="get" class="flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-1 basis-full sm:basis-48">
                    <label class="form-label" for="period">Period</label>
                    <select id="period" name="period" class="crm-input">
                        <option value="today" @selected($period === 'today')>Today</option>
                        <option value="week" @selected($period === 'week')>This week</option>
                        <option value="month" @selected($period === 'month')>This month</option>
                        <option value="custom" @selected($period === 'custom')>Custom range</option>
                    </select>
                </div>
                <div class="min-w-0 flex-1 basis-40">
                    <label class="form-label" for="from">From</label>
                    <input id="from" type="date" name="from" class="crm-input" value="{{ request('from') }}">
                </div>
                <div class="min-w-0 flex-1 basis-40">
                    <label class="form-label" for="to">To</label>
                    <input id="to" type="date" name="to" class="crm-input" value="{{ request('to') }}">
                </div>
                <button class="btn btn-primary w-full sm:w-auto" type="submit">Apply filters</button>
                @if ($hasGrowth ?? false)
                    <div class="flex w-full flex-wrap gap-2 xl:ml-auto xl:w-auto">
                        <a class="btn btn-secondary" href="{{ route('growth.exports.orders') }}">Export orders CSV</a>
                        <a class="btn btn-secondary" href="{{ route('growth.dashboard') }}">Growth dashboard</a>
                    </div>
                @endif
            </form>
        </section>

        @if ($hasGrowth ?? false)
            <section class="insights-panel rounded-2xl border border-border bg-card p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-primary">Saved report presets</h2>
                        <p class="mt-1 text-sm text-secondary">Save this filter setup for quick access later.</p>
                    </div>
                </div>
                <form method="post" action="{{ route('growth.report-presets.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="report_key" value="insights">
                    <input type="hidden" name="filters[period]" value="{{ $period }}">
                    <input type="hidden" name="filters[from]" value="{{ request('from') }}">
                    <input type="hidden" name="filters[to]" value="{{ request('to') }}">
                    <div class="min-w-0 flex-1 basis-56">
                        <label class="form-label" for="preset_name">Preset name</label>
                        <input id="preset_name" name="name" required class="crm-input" placeholder="e.g. This month">
                    </div>
                    <button class="btn btn-secondary w-full sm:w-auto" type="submit">Save current filters</button>
                </form>
                <ul class="mt-4 divide-y divide-border text-sm">
                    @forelse ($savedPresets as $preset)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                            <a class="text-accent underline underline-offset-4" href="{{ route('insights.index', $preset->filters ?? []) }}">{{ $preset->name }}</a>
                            <form method="post" action="{{ route('growth.report-presets.destroy', $preset) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-secondary" type="submit">Delete</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-2 text-secondary">No saved presets yet.</li>
                    @endforelse
                </ul>
            </section>
        @endif

        <section aria-labelledby="insights-key-metrics" class="space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="insights-key-metrics" class="text-sm font-semibold text-primary">Key figures</h2>
                <span class="text-xs text-muted">{{ $insights['period_label'] }}</span>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
                @foreach ($primaryMetrics as [$label, $value, $icon, $href, $note])
                    <a href="{{ $href }}" class="insights-metric group rounded-xl border border-border bg-card px-3 py-3 no-underline transition-colors hover:border-accent/50 hover:bg-surface sm:px-4 sm:py-3.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-[11px] font-medium leading-snug text-secondary sm:text-xs">{{ $label }}</p>
                                <p class="mt-1.5 break-words text-lg font-semibold leading-none tracking-tight text-primary tabular-nums sm:text-xl">{{ $value }}</p>
                            </div>
                            <span class="insights-metric-icon flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-accent">
                                <x-icon :name="$icon" :size="16" />
                            </span>
                        </div>
                        <p class="mt-2 text-[11px] leading-snug text-muted sm:text-xs">{{ $note }}</p>
                    </a>
                @endforeach
            </div>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 sm:gap-3">
                @foreach ($supportingMetrics as [$label, $value, $icon, $href, $note])
                    <a href="{{ $href }}" class="insights-metric group flex min-w-0 items-center gap-3 rounded-xl border border-border bg-card px-3 py-2.5 no-underline transition-colors hover:border-accent/50 hover:bg-surface sm:px-4">
                        <span class="insights-metric-icon flex size-8 shrink-0 items-center justify-center rounded-lg bg-surface text-accent">
                            <x-icon :name="$icon" :size="16" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[11px] font-medium text-secondary sm:text-xs">{{ $label }}</span>
                            <span class="mt-0.5 block truncate text-sm font-semibold text-primary tabular-nums">{{ $value }}</span>
                            <span class="mt-0.5 block truncate text-[11px] text-muted sm:text-xs">{{ $note }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="insights-panel rounded-xl border border-border bg-card p-4 sm:p-5" aria-labelledby="orders-trend-title">
            <div class="insights-panel-heading mb-3 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="orders-trend-title" class="text-sm font-semibold text-primary sm:text-base">Orders received and completed</h2>
                    <p class="mt-1 text-xs text-secondary sm:text-sm">By order date. Completed counts show which period orders are now complete.</p>
                </div>
                <span class="rounded-full border border-border bg-surface px-2.5 py-1 text-xs text-muted">{{ $insights['period_label'] }}</span>
            </div>
            @if ($insights['orders_received'] > 0)
                <x-chart
                    type="bar"
                    height="14rem"
                    :config="$ordersTrendChart"
                    aria-label="Grouped bar chart of orders received and currently completed by date for the selected period"
                />
                <p class="sr-only">{{ $insights['orders_received'] }} orders were received; {{ $insights['orders_completed'] }} of those orders are now completed.</p>
            @else
                <div class="insights-empty-state flex min-h-40 flex-col items-center justify-center rounded-xl bg-surface px-5 py-8 text-center">
                    <span class="flex size-10 items-center justify-center rounded-lg border border-border bg-card text-muted"><x-icon name="package" :size="18" /></span>
                    <p class="mt-3 text-sm font-medium text-primary">No orders in this period</p>
                    <p class="mt-1 max-w-sm text-xs text-secondary sm:text-sm">Orders received in the selected date range will appear here.</p>
                </div>
            @endif
        </section>

        <div class="grid gap-3 lg:grid-cols-2 lg:gap-4">
            <section class="insights-panel min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5" aria-labelledby="job-type-title">
                <div class="mb-3">
                    <h2 id="job-type-title" class="text-sm font-semibold text-primary sm:text-base">Job types</h2>
                    <p class="mt-1 text-xs text-secondary sm:text-sm">Orders by print or design service.</p>
                </div>
                @if ($jobTypes->isNotEmpty())
                    <ul class="space-y-3">
                        @foreach ($jobTypes as $type => $count)
                            <li>
                                <div class="mb-1 flex items-center justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-medium text-primary">{{ RelataLabels::label('job_type', $type) }}</span>
                                    <span class="shrink-0 text-xs text-secondary tabular-nums sm:text-sm">{{ $count }}</span>
                                </div>
                                <div class="insights-meter h-1.5 overflow-hidden rounded-full bg-surface" role="img" aria-label="{{ RelataLabels::label('job_type', $type) }}: {{ $count }} {{ $count === 1 ? 'order' : 'orders' }}">
                                    <div class="h-full rounded-full bg-accent" style="width: {{ min(100, ($count / $jobTypeMax) * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="insights-empty-state flex min-h-36 items-center justify-center rounded-xl bg-surface px-5 text-center text-sm text-secondary">No orders in this period yet.</div>
                @endif
            </section>

            <section class="insights-panel min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5" aria-labelledby="payment-method-title">
                <div class="mb-3">
                    <h2 id="payment-method-title" class="text-sm font-semibold text-primary sm:text-base">Payment methods</h2>
                    <p class="mt-1 text-xs text-secondary sm:text-sm">Recorded and confirmed payment entries.</p>
                </div>
                @if ($paymentMethods->isNotEmpty())
                    <div class="grid items-center gap-4 sm:grid-cols-[9rem_minmax(0,1fr)]">
                        <x-chart type="donut" height="9rem" :config="$paymentMethodChart" aria-label="Donut chart of recorded payment entries by method" />
                        <ul class="space-y-2.5">
                            @foreach ($paymentMethods as $method => $count)
                                @php($methodLabel = PaymentMethod::tryFrom($method)?->label() ?? ucfirst(str_replace('_', ' ', $method)))
                                <li>
                                    <div class="mb-1 flex items-center justify-between gap-3 text-sm">
                                        <span class="min-w-0 truncate font-medium text-primary">{{ $methodLabel }}</span>
                                        <span class="shrink-0 text-xs text-secondary tabular-nums">{{ $count }} · {{ (int) round(($count / $paymentMethodTotal) * 100) }}%</span>
                                    </div>
                                    <div class="insights-meter h-1 overflow-hidden rounded-full bg-surface" aria-hidden="true">
                                        <div class="h-full rounded-full bg-accent/80" style="width: {{ min(100, ($count / $paymentMethodMax) * 100) }}%"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <div class="insights-empty-state flex min-h-36 items-center justify-center rounded-xl bg-surface px-5 text-center text-sm text-secondary">No confirmed payments in this period.</div>
                @endif
            </section>
        </div>

        <div class="grid gap-3 lg:grid-cols-2 lg:gap-4">
            <section class="insights-panel min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5" aria-labelledby="busiest-days-title">
                <div class="mb-3">
                    <h2 id="busiest-days-title" class="text-sm font-semibold text-primary sm:text-base">Busiest days</h2>
                    <p class="mt-1 text-xs text-secondary sm:text-sm">When orders were received, in {{ strtolower($insights['period_label']) }}.</p>
                </div>
                @if ($insights['busiest_days']->isNotEmpty())
                    <ul class="space-y-3">
                        @foreach ($insights['busiest_days'] as $day => $count)
                            <li>
                                <div class="mb-1 flex items-center justify-between gap-3 text-sm">
                                    <span class="font-medium text-primary">{{ $day }}</span>
                                    <span class="text-xs text-secondary tabular-nums sm:text-sm">{{ $count }} {{ $count === 1 ? 'order' : 'orders' }}</span>
                                </div>
                                <div class="insights-meter h-1.5 overflow-hidden rounded-full bg-surface" role="img" aria-label="{{ $day }}: {{ $count }} {{ $count === 1 ? 'order' : 'orders' }}">
                                    <div class="h-full rounded-full bg-accent" style="width: {{ min(100, ($count / $busiestDayMax) * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="insights-empty-state flex min-h-32 items-center justify-center rounded-xl bg-surface px-5 text-center text-sm text-secondary">No orders to compare yet.</div>
                @endif
            </section>

            <section class="insights-panel min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5" aria-labelledby="top-customers-title">
                <div class="mb-3">
                    <h2 id="top-customers-title" class="text-sm font-semibold text-primary sm:text-base">Top customers</h2>
                    <p class="mt-1 text-xs text-secondary sm:text-sm">Customers with the most orders in this period.</p>
                </div>
                @if ($insights['top_customers']->isNotEmpty())
                    <ol class="divide-y divide-border">
                        @foreach ($insights['top_customers'] as $index => $customer)
                            <li class="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0">
                                <span class="flex size-7 shrink-0 items-center justify-center rounded-md bg-surface text-[11px] font-semibold text-muted tabular-nums">{{ $index + 1 }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-3 text-sm">
                                        <a class="truncate font-medium text-accent underline-offset-4 hover:underline" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                                        <span class="shrink-0 text-xs text-secondary tabular-nums sm:text-sm">{{ $customer->print_orders_count }}</span>
                                    </div>
                                    <div class="insights-meter mt-1.5 h-1 overflow-hidden rounded-full bg-surface" aria-hidden="true">
                                        <div class="h-full rounded-full bg-accent/75" style="width: {{ min(100, ($customer->print_orders_count / $topCustomerOrderMax) * 100) }}%"></div>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <div class="insights-empty-state flex min-h-32 items-center justify-center rounded-xl bg-surface px-5 text-center text-sm text-secondary">Customer activity will appear here after orders are placed.</div>
                @endif
            </section>
        </div>

        @if ($showBranches)
            <section class="insights-panel rounded-xl border border-border bg-card p-4 sm:p-5" aria-labelledby="branch-comparison-title">
                <div class="mb-3">
                    <h2 id="branch-comparison-title" class="text-sm font-semibold text-primary sm:text-base">Branch comparison</h2>
                    <p class="mt-1 text-xs text-secondary sm:text-sm">Order volume and quoted value for the selected period. Longer bars show stronger branch activity.</p>
                </div>
                <ul class="space-y-3">
                    @foreach ($insights['branch_comparison'] as $index => $row)
                        @php($share = min(100, ((int) $row->orders_count / $branchOrderMax) * 100))
                        <li class="rounded-lg border border-border/70 bg-surface/60 px-3 py-3 sm:px-4">
                            <div class="flex flex-wrap items-start justify-between gap-2 text-sm">
                                <div class="min-w-0">
                                    <p class="font-medium text-primary">{{ $row->branch?->name ?? 'Unassigned' }}</p>
                                    <p class="mt-0.5 text-xs text-muted">{{ $index === 0 ? 'Leading this period' : 'Relative to the busiest branch' }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-primary tabular-nums">{{ $row->orders_count }} <span class="text-xs font-normal text-secondary">orders</span></p>
                                    <p class="mt-0.5 text-xs text-secondary tabular-nums">{{ RelataLabels::money((float) $row->quoted_sum) }} quoted</p>
                                </div>
                            </div>
                            <div class="insights-meter mt-2.5 h-2 overflow-hidden rounded-full bg-page" role="img" aria-label="{{ $row->branch?->name ?? 'Unassigned' }}: {{ $row->orders_count }} orders">
                                <div class="h-full rounded-full {{ $index === 0 ? 'bg-accent' : 'bg-accent/55' }}" style="width: {{ $share }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
