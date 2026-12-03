@extends('layouts.app')

@section('title', 'Receipt '.$receipt->receipt_number.' · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Receipt {{ $receipt->receipt_number }}</h1>
                <p class="text-sm text-secondary">Order {{ $order->reference }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" onclick="window.print()">Print</button>
                <a class="btn btn-primary" href="{{ route('orders.receipts.pdf', $order) }}">Download PDF</a>
                <a class="btn btn-secondary" href="{{ route('orders.show', $order) }}">Back to order</a>
            </div>
        </div>

        <div class="receipt-host">
            {!! $documentHtml !!}
        </div>
    </div>
@endsection
