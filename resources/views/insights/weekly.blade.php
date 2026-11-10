@extends('layouts.app')

@php
    use App\Support\RelataLabels;
@endphp

@section('title', 'Weekly summary · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-3xl print:max-w-none">
        <div class="mb-6 flex items-start justify-between gap-4 print:mb-4">
            <div>
                <p class="text-sm text-muted">{{ $shop->name }}</p>
                <h1 class="text-2xl font-semibold">Weekly summary</h1>
                <p class="text-sm text-secondary">{{ $insights['period_label'] }} · Africa/Accra</p>
            </div>
            <button class="btn btn-primary print:hidden" type="button" onclick="window.print()">Save as PDF</button>
        </div>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div class="rounded border border-border p-4"><dt class="text-muted">Orders received</dt><dd class="text-2xl font-semibold">{{ $insights['orders_received'] }}</dd></div>
            <div class="rounded border border-border p-4"><dt class="text-muted">Orders completed</dt><dd class="text-2xl font-semibold">{{ $insights['orders_completed'] }}</dd></div>
            <div class="rounded border border-border p-4"><dt class="text-muted">Money collected</dt><dd class="text-2xl font-semibold">{{ RelataLabels::money($insights['money_collected']) }}</dd></div>
            <div class="rounded border border-border p-4"><dt class="text-muted">Outstanding</dt><dd class="text-2xl font-semibold">{{ RelataLabels::money($insights['outstanding']) }}</dd></div>
        </dl>
    </div>
@endsection
