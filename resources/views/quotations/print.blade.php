<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $quotation->reference }}</title>@vite(['resources/css/app.css'])</head>
<body class="bg-white p-8 text-black">
    <div class="mb-6 flex justify-between">
        <div><h1 class="text-2xl font-bold">{{ $shop->name }}</h1><p>Quotation {{ $quotation->reference }}</p></div>
        <button class="btn print:hidden" onclick="window.print()">Save as PDF</button>
    </div>
    <p>Customer: {{ $quotation->customer?->name }}</p>
    <p>Total: {{ \App\Support\RelataLabels::money((float) $quotation->total) }}</p>
    <p>Valid until: {{ optional($quotation->valid_until)->timezone('Africa/Accra')->format('j M Y') }}</p>
</body></html>
