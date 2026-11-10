@extends('layouts.app')
@section('title', 'Growth dashboard · '.config('app.name'))
@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Owner dashboard</h1>
            <p class="text-sm text-secondary">All branches · this month · Africa/Accra</p>
        </div>
        <a class="btn btn-secondary" href="{{ route('growth.exports.orders') }}">Export orders CSV</a>
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Orders this month</p><p class="mt-2 text-3xl font-semibold">{{ $data['orders_this_month'] }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Quoted value</p><p class="mt-2 text-3xl font-semibold">{{ \App\Support\RelataLabels::money($data['quoted_this_month']) }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Open orders</p><p class="mt-2 text-3xl font-semibold">{{ $data['open_orders'] }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Overdue</p><p class="mt-2 text-3xl font-semibold">{{ $data['overdue_orders'] }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Awaiting proof replies</p><p class="mt-2 text-3xl font-semibold">{{ $data['awaiting_proofs'] }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Ready for collection</p><p class="mt-2 text-3xl font-semibold">{{ $data['ready_for_collection'] }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Outstanding balances</p><p class="mt-2 text-3xl font-semibold">{{ \App\Support\RelataLabels::money($data['outstanding_balances_ghs']) }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Confirmed payments (month)</p><p class="mt-2 text-3xl font-semibold">{{ \App\Support\RelataLabels::money($data['confirmed_payments_this_month_ghs']) }}</p></div>
        <div class="rounded-xl border border-border bg-card p-5"><p class="text-sm text-muted">Est. subscription monthly</p><p class="mt-2 text-3xl font-semibold">{{ \App\Support\RelataLabels::money($data['billing_summary']['subscription_monthly_ghs'] ?? 0) }}</p></div>
    </div>
    <section class="mt-8 rounded-xl border border-border bg-card p-5">
        <h2 class="text-sm font-semibold uppercase text-muted">Staff workload</h2>
        <ul class="mt-4 space-y-2 text-sm">
            @forelse ($data['workload'] as $userId => $count)
                <li class="flex justify-between"><span>Staff #{{ $userId }}</span><span>{{ $count }} open jobs</span></li>
                <li aria-hidden="true"><div class="h-2 rounded bg-surface"><div class="h-2 rounded bg-accent" style="width: {{ min(100, $count * 10) }}%"></div></div></li>
            @empty
                <li class="text-secondary">No assigned jobs yet.</li>
            @endforelse
        </ul>
    </section>
@endsection
