@extends('layouts.app')
@section('title', $invoice->reference.' · '.config('app.name'))
@section('content')
    <div class="mb-6 flex justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ $invoice->reference }}</h1>
            <p class="text-sm text-secondary">{{ $invoice->customer?->name }} · {{ \App\Support\RelataLabels::money((float) $invoice->total) }}</p>
        </div>
        <a class="btn btn-primary" href="{{ route('invoices.print', $invoice) }}" target="_blank">Print / PDF</a>
    </div>
@endsection
