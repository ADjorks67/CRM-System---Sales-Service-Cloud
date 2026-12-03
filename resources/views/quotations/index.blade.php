@extends('layouts.app')
@section('title', 'Quotations · '.config('app.name'))
@section('content')
    <div class="mb-6 flex justify-between gap-3">
        <h1 class="text-2xl font-semibold">Quotations</h1>
        <a class="btn btn-primary" href="{{ route('quotations.create') }}">New quotation</a>
    </div>
    <div class="overflow-x-auto rounded-xl border border-border bg-card">
        <table class="crm-table-cards min-w-full text-sm">
            <thead><tr class="border-b border-border text-left text-muted"><th class="px-4 py-3">Reference</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Status</th></tr></thead>
            <tbody>
                @forelse ($quotations as $quotation)
                    <tr class="border-t border-border hover:bg-surface">
                        <td class="px-4 py-3" data-label="Reference"><a class="text-accent underline" href="{{ route('quotations.show', $quotation) }}">{{ $quotation->reference }}</a></td>
                        <td class="px-4 py-3" data-label="Customer">{{ $quotation->customer?->name ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="Total">{{ \App\Support\RelataLabels::money((float) $quotation->total) }}</td>
                        <td class="px-4 py-3" data-label="Status">{{ ucfirst($quotation->status) }}</td>
                    </tr>
                @empty
                    <tr><td class="px-4 py-6 text-secondary" colspan="4">No quotations yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $quotations->links() }}</div>
@endsection
