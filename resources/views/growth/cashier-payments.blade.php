@extends('layouts.app')

@section('title', 'Cashier payments · '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Weekly payments</h1>
            <p class="text-sm text-secondary">{{ $period }}</p>
        </div>
        <button class="btn btn-primary w-full sm:w-auto" type="button" onclick="window.print()">Print</button>
    </div>

    <dl class="grid gap-4 sm:grid-cols-3">
        <div class="rounded border border-border p-4">
            <dt class="text-muted">Recorded by me</dt>
            <dd class="text-2xl font-semibold">GH₵ {{ number_format($mineTotal, 2) }}</dd>
            <p class="text-xs text-muted">{{ $mineCount }} confirmed</p>
        </div>
        <div class="rounded border border-border p-4">
            <dt class="text-muted">Confirmed at this branch</dt>
            <dd class="text-2xl font-semibold">GH₵ {{ number_format($branchCollected, 2) }}</dd>
        </div>
        <div class="rounded border border-border p-4">
            <dt class="text-muted">Outstanding balances</dt>
            <dd class="text-2xl font-semibold">GH₵ {{ number_format($outstanding, 2) }}</dd>
        </div>
    </dl>
@endsection
