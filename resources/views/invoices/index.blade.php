@extends('layouts.app')
@section('title', 'Invoices · '.config('app.name'))
@section('content')
    <div class="mb-6 flex justify-between gap-3">
        <h1 class="text-2xl font-semibold">Invoices</h1>
        <a class="btn btn-primary" href="{{ route('invoices.create') }}">New invoice</a>
    </div>
    <div class="overflow-x-auto rounded-xl border border-border bg-card">
        <table class="crm-table-cards min-w-full text-sm">
            <thead><tr class="border-b border-border text-left text-muted"><th class="px-4 py-3">Reference</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Status</th></tr></thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr class="border-t border-border">
                        <td class="px-4 py-3" data-label="Reference"><a class="text-accent underline" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->reference }}</a></td>
                        <td class="px-4 py-3" data-label="Customer">{{ $invoice->customer?->name ?? '—' }}</td>
                        <td class="px-4 py-3" data-label="Total">{{ \App\Support\RelataLabels::money((float) $invoice->total) }}</td>
                        <td class="px-4 py-3" data-label="Status">{{ ucfirst($invoice->status) }}</td>
                    </tr>
                @empty
                    <tr><td class="px-4 py-6 text-secondary" colspan="4">No invoices yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $invoices->links() }}</div>
@endsection
