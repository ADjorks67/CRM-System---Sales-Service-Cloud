<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title') — {{ config('app.name', 'Relata') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <header class="border-b border-[var(--border)]">
        <div class="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('welcome') }}" aria-label="{{ config('app.name', 'Relata') }} home">
                <x-logo size="sm" theme="dark" />
            </a>
            <a href="{{ route('welcome') }}" class="text-sm text-[var(--accent)] underline">Back to Relata</a>
        </div>
    </header>

    <main class="mx-auto w-full max-w-3xl px-4 py-10 sm:py-14">
        <p class="text-xs font-semibold uppercase tracking-wide text-[var(--text-muted)]">@yield('eyebrow')</p>
        <h1 class="mt-2 text-2xl font-semibold sm:text-3xl">@yield('heading')</h1>
        <p class="mt-2 text-sm text-[var(--text-muted)]">
            Version {{ $version }} · Last updated {{ $updatedOn }}
        </p>

        <div class="mt-8 space-y-8 text-sm leading-relaxed text-[var(--text-secondary)]">
            @yield('sections')
        </div>

        <section class="mt-10 rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--surface)] p-5">
            <h2 class="text-base font-semibold text-[var(--text)]">Questions?</h2>
            <p class="mt-1 text-sm text-[var(--text-secondary)]">Contact {{ config('relata.contact.display_name') }} and we'll help.</p>
            <div class="mt-3">
                @include('partials.contact-actions')
            </div>
        </section>

        <p class="mt-8"><a class="text-[var(--accent)] underline" href="{{ route('welcome') }}">Back to Relata</a></p>
    </main>

    @include('partials.legal-footer')
</body>
</html>
