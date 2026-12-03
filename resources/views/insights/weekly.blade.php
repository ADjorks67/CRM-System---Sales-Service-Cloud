@extends('layouts.app')

@php
    use App\Enums\PaymentMethod;
    use App\Support\RelataLabels;

    $jobTypes = $insights['by_job_type'];
    $jobMax = max(1, (int) $jobTypes->max());
    $methodAmounts = $insights['by_payment_method_amount'];
    $weekDays = $insights['from']->timezone('Africa/Accra')->format('j M').' – '.$insights['to']->timezone('Africa/Accra')->format('j M Y');
    $collectedCount = (int) $insights['orders_received'];
    $completedCount = (int) $insights['orders_completed'];
    $outstandingAmount = (float) $insights['outstanding'];
@endphp

@section('title', 'Weekly Business Summary · '.config('app.name'))

@push('styles')
    <style>
        @media print {
            body { background: #fff !important; color: #171717 !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            #crm-sidebar, .crm-shell > header, .crm-shell > footer, .sidebar-backdrop, .weekly-report__toolbar { display: none !important; }
            .crm-shell { margin: 0 !important; min-height: 0 !important; }
            .crm-shell main { max-width: none !important; padding: 0 !important; }
            .weekly-report { max-width: none !important; color: #171717 !important; }
            .weekly-report section, .weekly-report article { break-inside: avoid; box-shadow: none !important; background: #fff !important; border-color: #d4d4d4 !important; }
            .weekly-report h1, .weekly-report h2, .weekly-report p, .weekly-report dt, .weekly-report dd, .weekly-report span { color: #171717 !important; }
        }
    </style>
@endpush

@section('content')
    <div class="weekly-report mx-auto max-w-6xl space-y-6">
        <header class="flex flex-col gap-5 border-b border-border pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-medium text-secondary">{{ $shop->name }}@if ($reportBranch) · {{ $reportBranch->name }}@endif</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">Weekly Business Summary</h1>
                <p class="mt-2 text-sm text-secondary">Monday–Sunday · {{ $weekDays }} · Africa/Accra</p>
                <p class="mt-1 text-xs text-muted">Generated {{ $reportGeneratedAt->format('j M Y, g:ia') }}</p>
            </div>
            <div class="weekly-report__toolbar flex flex-wrap gap-2">
                <a href="{{ route('insights.index') }}" class="btn">Insights</a>
                <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save as PDF</button>
            </div>
        </header>

        <section aria-label="Key performance summary">
            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ([
                    ['label' => 'Orders received', 'value' => $insights['orders_received'], 'note' => 'Created this week', 'tone' => 'text-primary'],
                    ['label' => 'Orders completed', 'value' => $insights['orders_completed'], 'note' => 'Currently completed', 'tone' => 'text-accent'],
                    ['label' => 'Money collected', 'value' => RelataLabels::money($insights['money_collected']), 'note' => 'Recorded and confirmed', 'tone' => 'text-primary'],
                    ['label' => 'Outstanding balance', 'value' => RelataLabels::money($insights['outstanding']), 'note' => 'For orders received this week', 'tone' => 'text-primary'],
                ] as $card)
                    <div class="rounded-xl border border-border bg-surface p-4 sm:p-5">
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted">{{ $card['label'] }}</dt>
                        <dd class="tabular-metrics mt-3 break-words text-2xl font-semibold leading-tight {{ $card['tone'] }} sm:text-3xl">{{ $card['value'] }}</dd>
                        <p class="mt-2 text-xs text-secondary">{{ $card['note'] }}</p>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="grid gap-4 lg:grid-cols-[0.9fr_1.1fr]" aria-label="Order activity and popular job types">
            <article class="rounded-xl border border-border bg-surface p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div><h2 class="text-base font-semibold">Order activity</h2><p class="mt-1 text-xs text-secondary">Orders received during this reporting week</p></div>
                    <span class="rounded-md bg-page px-2.5 py-1 text-xs text-muted">{{ $insights['orders_received'] }} total</span>
                </div>
                <div class="mt-5 space-y-3">
                    @foreach ([['Completed', $insights['orders_completed'], 'bg-accent'], ['In progress', $insights['orders_in_progress'], 'bg-warning'], ['Overdue', $insights['orders_overdue'], 'bg-error']] as [$label, $count, $color])
                        <div class="flex items-center justify-between gap-4 rounded-lg bg-page/60 px-3 py-3">
                            <div class="flex items-center gap-3"><span class="h-2.5 w-2.5 rounded-full {{ $color }}"></span><span class="text-sm text-primary">{{ $label }}</span></div>
                            <span class="tabular-metrics text-lg font-semibold text-primary">{{ $count }}</span>
                        </div>
                    @endforeach
                </div>
            </article>

            <article class="rounded-xl border border-border bg-surface p-4 sm:p-5">
                <div><h2 class="text-base font-semibold">Popular job types</h2><p class="mt-1 text-xs text-secondary">Orders created this week</p></div>
                @if ($jobTypes->isNotEmpty())
                    <div class="mt-5 space-y-4">
                        @foreach ($jobTypes as $jobType => $count)
                            <div>
                                <div class="mb-1.5 flex items-center justify-between gap-3 text-sm"><span class="truncate text-primary">{{ $jobType ? RelataLabels::label('job_type', (string) $jobType) : 'Unspecified' }}</span><span class="tabular-metrics shrink-0 font-medium text-primary">{{ $count }} {{ \Illuminate\Support\Str::plural('order', $count) }}</span></div>
                                <div class="h-2 overflow-hidden rounded-full bg-page"><div class="h-full rounded-full bg-accent" style="width: {{ max(4, ($count / $jobMax) * 100) }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-5 rounded-lg bg-page px-4 py-6 text-center text-sm text-secondary">Job types will appear here when orders are received.</p>
                @endif
            </article>
        </section>

        <section class="grid gap-4 lg:grid-cols-[1.1fr_0.9fr]" aria-label="Payment summary and business summary">
            <article class="rounded-xl border border-border bg-surface p-4 sm:p-5">
                <div class="flex flex-wrap items-end justify-between gap-2"><div><h2 class="text-base font-semibold">Collected payments</h2><p class="mt-1 text-xs text-secondary">Confirmed and staff-recorded payments only</p></div><p class="tabular-metrics text-lg font-semibold">{{ RelataLabels::money($insights['money_collected']) }}</p></div>
                <div class="mt-4 divide-y divide-border">
                    @forelse ($methodAmounts as $methodKey => $amount)
                        @php($method = PaymentMethod::tryFrom((string) $methodKey))
                        <div class="flex items-center justify-between gap-4 py-3 text-sm"><span class="text-primary">{{ $method?->label() ?? 'Other' }}</span><span class="tabular-metrics font-medium text-primary">{{ RelataLabels::money($amount) }}</span></div>
                    @empty
                        <p class="py-5 text-sm text-secondary">No confirmed or recorded payments were collected this week.</p>
                    @endforelse
                    <div class="flex items-center justify-between gap-4 pt-3 text-sm font-semibold"><span>Total collected</span><span class="tabular-metrics">{{ RelataLabels::money($insights['money_collected']) }}</span></div>
                </div>
            </article>

            <article class="rounded-xl border border-border bg-surface p-4 sm:p-5">
                <h2 class="text-base font-semibold">This week at a glance</h2>
                <p class="mt-2 text-sm leading-6 text-secondary">{{ $collectedCount }} {{ \Illuminate\Support\Str::plural('order', $collectedCount) }} received, {{ $completedCount }} completed and {{ $insights['orders_in_progress'] }} still in progress. Outstanding balances total {{ RelataLabels::money($outstandingAmount) }}.</p>
                @if ($jobTypes->isNotEmpty())
                    <p class="mt-2 text-sm leading-6 text-secondary">Most common job type: <span class="font-medium text-primary">{{ $jobTypes->keys()->first() ? RelataLabels::label('job_type', (string) $jobTypes->keys()->first()) : 'Unspecified' }}</span> ({{ $jobTypes->first() }} {{ \Illuminate\Support\Str::plural('order', $jobTypes->first()) }}).</p>
                @else
                    <p class="mt-2 text-sm leading-6 text-secondary">No job type has been recorded for orders received this week.</p>
                @endif
                @if ((($insights['unassigned_orders'] ?? 0) + ($insights['unassigned_payments'] ?? 0)) > 0)
                    <p class="mt-3 border-t border-border pt-3 text-xs text-muted">Unassigned: {{ $insights['unassigned_orders'] }} {{ $insights['unassigned_orders'] === 1 ? 'order' : 'orders' }} and {{ $insights['unassigned_payments'] }} {{ $insights['unassigned_payments'] === 1 ? 'payment' : 'payments' }} have a missing or invalid branch and are excluded from these totals.</p>
                @endif
                <p class="mt-3 border-t border-border pt-3 text-xs text-muted">Customer payment claims awaiting review are excluded from collected totals.</p>
            </article>
        </section>

        @if ($showBranches && $insights['branch_comparison']->isNotEmpty())
            <section class="rounded-xl border border-border bg-surface p-4 sm:p-5" aria-label="Branch comparison">
                <div><h2 class="text-base font-semibold">Branch activity</h2><p class="mt-1 text-xs text-secondary">Orders received and quoted value this week</p></div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($insights['branch_comparison'] as $branchRow)
                        <article class="rounded-lg border border-border bg-page/50 p-4">
                            <h3 class="truncate text-sm font-semibold">{{ $branchRow->branch?->name ?? 'Unassigned' }}</h3>
                            <div class="mt-3 flex items-baseline justify-between gap-3"><span class="text-xs text-secondary">Orders</span><span class="tabular-metrics text-lg font-semibold">{{ $branchRow->orders_count }}</span></div>
                            <div class="mt-2 flex items-baseline justify-between gap-3"><span class="text-xs text-secondary">Quoted value</span><span class="tabular-metrics text-sm font-medium">{{ RelataLabels::money($branchRow->quoted_sum) }}</span></div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
