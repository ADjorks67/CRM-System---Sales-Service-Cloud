<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data requests — Relata</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <main class="mx-auto max-w-2xl px-4 py-10">
        <h1 class="text-2xl font-semibold">Export &amp; delete procedures</h1>
        <ol class="mt-4 list-decimal space-y-3 pl-5 text-sm text-[var(--text-secondary)]">
            <li>Customers should contact the shop that took their order first — the shop controls their customer records.</li>
            <li>Shop owners can export customer and order lists from Customers / Orders screens (CSV export arrives in Growth; until then use platform support).</li>
            <li>Platform support can purge a tenant after written owner confirmation. Artwork older than retention is removed by the nightly <code>relata:retention-cleanup</code> job.</li>
        </ol>
        <p class="mt-6"><a class="text-[var(--accent)] underline" href="{{ route('legal.privacy') }}">Privacy</a></p>
    </main>
</body>
</html>
