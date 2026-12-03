<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Track your order · {{ $shop->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/css/welcome.css'])
</head>
<body class="welcome-page min-h-screen antialiased">
    <main class="mx-auto max-w-md px-4 py-12">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-3xl font-semibold text-[var(--text)]">Track your order</h1>
        <p class="mt-2 text-sm text-[var(--text-secondary)]">Enter your order number and the last 4 digits of the phone used on the order.</p>

        <form method="post" action="{{ route('public.orders.track.lookup.store', $shop->slug) }}" class="mt-8 space-y-4 rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--surface)] p-5">
            @csrf
            <div>
                <label class="form-label" for="reference">Order number</label>
                <input id="reference" name="reference" required value="{{ old('reference') }}" class="crm-input" autocomplete="off">
                @error('reference')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="form-label" for="phone_last4">Last 4 digits of phone</label>
                <input id="phone_last4" name="phone_last4" required maxlength="4" pattern="\d{4}" inputmode="numeric" class="crm-input" autocomplete="off">
                @error('phone_last4')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full" type="submit">Track order</button>
        </form>
    </main>
    @include('partials.legal-footer')
</body>
</html>
