@extends('layouts.app')
@section('title', $quotation->reference.' · '.config('app.name'))
@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">{{ $quotation->reference }}</h1>
                <p class="text-sm text-secondary">
                    {{ $quotation->customer?->name }} · {{ ucfirst($quotation->status) }} ·
                    {{ \App\Support\RelataLabels::money((float) $quotation->total) }}
                    @if ($quotation->valid_until) · valid until {{ $quotation->valid_until->timezone('Africa/Accra')->format('j M Y') }}@endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="btn btn-secondary" href="{{ route('quotations.print', $quotation) }}" target="_blank" rel="noopener">Print</a>
                <a class="btn btn-primary" href="{{ route('quotations.pdf', $quotation) }}">Download PDF</a>
                <a class="btn btn-secondary" href="{{ $publicUrl }}" target="_blank" rel="noopener">Public link</a>
                <a class="btn btn-secondary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">Send on WhatsApp</a>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($quotation->status === 'draft')
                <form method="post" action="{{ route('quotations.send', $quotation) }}">@csrf<button class="btn btn-primary" type="submit">Mark sent</button></form>
            @endif
            @if (in_array($quotation->status, ['draft', 'sent'], true))
                <form method="post" action="{{ route('quotations.accept', $quotation) }}">@csrf<button class="btn btn-secondary" type="submit">Mark accepted</button></form>
            @endif
            <a class="btn btn-secondary" href="{{ route('invoices.create', ['quotation_id' => $quotation->id]) }}">Create invoice</a>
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
