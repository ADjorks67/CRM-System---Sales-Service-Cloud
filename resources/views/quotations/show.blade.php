@extends('layouts.app')
@section('title', $quotation->reference.' · '.config('app.name'))
@section('content')
    <div class="mb-6 flex flex-wrap justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ $quotation->reference }}</h1>
            <p class="text-sm text-secondary">{{ $quotation->customer?->name }} · {{ ucfirst($quotation->status) }} · {{ \App\Support\RelataLabels::money((float) $quotation->total) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="btn btn-secondary" href="{{ route('quotations.print', $quotation) }}" target="_blank">Print / PDF</a>
            @if ($quotation->status === 'draft')
                <form method="post" action="{{ route('quotations.send', $quotation) }}">@csrf<button class="btn btn-primary" type="submit">Mark sent</button></form>
            @endif
            @if (in_array($quotation->status, ['draft', 'sent'], true))
                <form method="post" action="{{ route('quotations.accept', $quotation) }}">@csrf<button class="btn" type="submit">Accept</button></form>
            @endif
            <form method="post" action="{{ route('invoices.store') }}">
                @csrf
                <input type="hidden" name="quotation_id" value="{{ $quotation->id }}">
                <input type="hidden" name="total" value="{{ $quotation->total }}">
                <button class="btn btn-primary" type="submit">Create invoice</button>
            </form>
        </div>
    </div>
@endsection
