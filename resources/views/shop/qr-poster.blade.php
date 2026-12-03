<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Order QR poster · {{ $company->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        :root {
            --bg: #0b0c0c;
            --card: #191a1b;
            --text: #f4f4f5;
            --muted: #a1a1aa;
            --accent: #e8b84a;
            --border: #2a2b2c;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: Georgia, "Times New Roman", serif;
            background: var(--bg);
            color: var(--text);
        }
        .toolbar {
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
            padding: 1rem 1.25rem;
        }
        .toolbar a, .toolbar button {
            appearance: none;
            border: 1px solid var(--border);
            background: var(--card);
            color: var(--text);
            border-radius: 0.5rem;
            padding: 0.55rem 0.9rem;
            font: 600 0.9rem system-ui, sans-serif;
            text-decoration: none;
            cursor: pointer;
        }
        .toolbar button.primary {
            background: var(--accent);
            color: #111;
            border-color: var(--accent);
        }
        .poster {
            max-width: 28rem;
            margin: 0 auto 2rem;
            padding: 2rem 1.5rem 2.5rem;
            border: 1px solid var(--border);
            border-radius: 1rem;
            background: var(--card);
            text-align: center;
        }
        .eyebrow {
            margin: 0;
            font: 700 0.75rem/1.2 system-ui, sans-serif;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--accent);
        }
        h1 {
            margin: 0.75rem 0 0.35rem;
            font-size: 2rem;
            line-height: 1.15;
        }
        .tagline {
            margin: 0 0 1.5rem;
            color: var(--muted);
            font: 400 1rem/1.45 system-ui, sans-serif;
        }
        .qr {
            display: block;
            width: 16rem;
            height: 16rem;
            margin: 0 auto 1.25rem;
            background: #fff;
            border-radius: 0.75rem;
            padding: 0.75rem;
        }
        .url {
            word-break: break-all;
            font: 600 0.95rem/1.4 ui-monospace, monospace;
            color: var(--text);
        }
        .hint {
            margin: 1.25rem 0 0;
            color: var(--muted);
            font: 400 0.9rem/1.45 system-ui, sans-serif;
        }
        @media print {
            body { background: #fff; color: #111; }
            .toolbar { display: none !important; }
            .poster {
                border: 0;
                border-radius: 0;
                background: #fff;
                max-width: none;
                margin: 0;
                padding: 1.5cm;
            }
            .eyebrow { color: #111; }
            .tagline, .hint { color: #444; }
            .url { color: #111; }
        }
        @media (max-width: 320px) {
            .poster { padding: 1.25rem 1rem 1.75rem; margin: 0 0.5rem 1.5rem; }
            h1 { font-size: 1.5rem; }
            .qr { width: 12rem; height: 12rem; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('shop.settings.edit') }}">Back to settings</a>
        <button class="primary" type="button" onclick="window.print()">Print poster</button>
    </div>

    <main class="poster">
        <p class="eyebrow">Relata · Order here</p>
        <h1>{{ $company->name }}</h1>
        <p class="tagline">Scan to send your print job. No account needed.</p>
        <img class="qr" src="{{ $qrImageUrl }}" width="320" height="320" alt="QR code for {{ $company->name }} order link">
        <p class="url">{{ $orderUrl }}</p>
        <p class="hint">Prefer typing? Open the link above on your phone and attach your files.</p>
    </main>
</body>
</html>
