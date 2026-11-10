<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy — Relata</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <main class="mx-auto max-w-2xl px-4 py-10 prose prose-invert">
        <h1>Privacy</h1>
        <p>Relata helps Ghana printing shops take and track orders. Shops are the data controllers for customer order data they collect. Relata processes that data to provide the service.</p>
        <p>We store order details, contact phone numbers, payment claims, and artwork files needed to fulfil print jobs. Artwork is retained for a limited period after collection (default 30 days) then deleted.</p>
        <p>For export or deletion requests, use <a href="{{ route('legal.data-requests') }}">data requests</a> or email the shop that took your order.</p>
        <p><a href="{{ route('welcome') }}">Back</a></p>
    </main>
</body>
</html>
