@php
    $relataContact = config('relata.contact');
    $relataWhatsapp = preg_replace('/\D+/', '', (string) ($relataContact['whatsapp'] ?? ''));
    $relataEmail = $relataContact['email'] ?? null;
@endphp
@if (filled($relataWhatsapp) || filled($relataEmail))
    <div class="flex flex-wrap items-center gap-3">
        @if (filled($relataWhatsapp))
            <a class="btn btn-primary" href="https://wa.me/{{ $relataWhatsapp }}?text={{ rawurlencode('Hi '.($relataContact['display_name'] ?? 'Relata').', I need help with Relata.') }}" target="_blank" rel="noopener noreferrer">Message us on WhatsApp</a>
        @endif
        @if (filled($relataEmail))
            <a class="btn btn-secondary" href="#" data-relata-email
               data-email-user="{{ \Illuminate\Support\Str::before($relataEmail, '@') }}"
               data-email-domain="{{ \Illuminate\Support\Str::after($relataEmail, '@') }}">Email us</a>
        @endif
    </div>
    @if (filled($relataEmail))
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
@endif
