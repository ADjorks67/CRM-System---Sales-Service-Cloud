@php
    $footerWhatsapp = preg_replace('/\D+/', '', (string) (config('relata.contact.whatsapp') ?? ''));
    $footerEmail = config('relata.contact.email');
@endphp
<footer class="mt-auto border-t border-[var(--border)] py-4">
    <div class="mx-auto flex w-full max-w-3xl flex-wrap items-center justify-center gap-x-5 gap-y-2 px-4 text-center text-xs text-[var(--text-muted)]">
        <span>&copy; {{ now()->year }} {{ config('app.name', 'Relata') }}</span>
        <a class="underline hover:text-[var(--text)]" href="{{ route('legal.terms') }}">Terms</a>
        <a class="underline hover:text-[var(--text)]" href="{{ route('legal.privacy') }}">Privacy</a>
        <a class="underline hover:text-[var(--text)]" href="{{ route('legal.data-requests') }}">Data requests</a>
        @if (filled($footerWhatsapp))
            <a class="underline hover:text-[var(--text)]" href="https://wa.me/{{ $footerWhatsapp }}" target="_blank" rel="noopener noreferrer">Contact</a>
        @elseif (filled($footerEmail))
            <a class="underline hover:text-[var(--text)]" href="#" data-relata-email
               data-email-user="{{ \Illuminate\Support\Str::before($footerEmail, '@') }}"
               data-email-domain="{{ \Illuminate\Support\Str::after($footerEmail, '@') }}">Contact</a>
        @endif
    </div>
</footer>
@if (blank($footerWhatsapp) && filled($footerEmail))
    <script>
        (function () {
            document.querySelectorAll('a[data-relata-email]').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    event.preventDefault();
                    var address = link.dataset.emailUser + '@' + link.dataset.emailDomain;
                    window.location.href = 'mail' + 'to:' + address;
                });
            });
        })();
    </script>
@endif
