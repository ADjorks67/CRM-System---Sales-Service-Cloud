@extends('layouts.app')
@section('title', $invoice->reference.' · '.config('app.name'))
@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">{{ $invoice->reference }}</h1>
                <p class="text-sm text-secondary">
                    {{ $invoice->customer?->name }} · {{ ucfirst($invoice->status) }} ·
                    {{ \App\Support\RelataLabels::money((float) $invoice->total) }}
                    @if ($invoice->due_at) · due {{ $invoice->due_at->timezone('Africa/Accra')->format('j M Y') }}@endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="btn btn-secondary" href="{{ route('invoices.print', $invoice) }}" target="_blank" rel="noopener">Print</a>
                <a class="btn btn-primary" href="{{ route('invoices.pdf', $invoice) }}">Download PDF</a>
                <a class="btn btn-secondary" href="{{ $publicUrl }}" target="_blank" rel="noopener">Public link</a>
                <a class="btn btn-secondary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">Send on WhatsApp</a>
            </div>
        </div>

        @if (session('success'))
            <p class="rounded-lg border border-border bg-surface px-3 py-2 text-sm text-secondary">{{ session('success') }}</p>
        @endif
        @if (session('whatsapp_url'))
            <p class="rounded-lg border border-border bg-surface px-3 py-2 text-sm">
                <a class="font-medium text-accent underline" href="{{ session('whatsapp_url') }}" target="_blank" rel="noopener">Open WhatsApp with the customer</a>
            </p>
        @endif

        <div class="receipt-host">
            {!! $documentHtml !!}
        </div>
    </div>
@endsection
