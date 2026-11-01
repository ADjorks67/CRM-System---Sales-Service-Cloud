@php
    $primaryLabel = 'Create your shop';
    $primaryUrl = route('register.shop');
    $features = [
        ['Orders', 'Public order link', 'Customers scan a QR or open your link. No customer accounts.', 'funnel'],
        ['Files', 'Artwork in one place', 'Keep every file with the order — private storage, not WhatsApp chaos.', 'building'],
        ['Deadlines', 'Requested vs confirmed', 'Customers request a time; you confirm the promise separately.', 'flag'],
        ['Payments', 'Cash and MoMo', 'Record payments made to your shop. Relata never holds your money.', 'headset'],
        ['Today', 'What needs attention', 'See due, overdue, waiting on customer, and ready for collection.', 'calendar'],
        ['Customers', 'History by phone', 'Recognise return customers and their past jobs.', 'chart'],
        ['Proofs', 'Approve before print', 'Share a proof; the customer approves or asks for changes.', 'search'],
        ['Branches', 'One shop, clear link', 'Starter includes your main branch and a public order page.', 'shield'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Relata') }} — CRM for printing shops</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@600;800&display=swap" rel="stylesheet">
    @vite(['resources/css/welcome.css', 'resources/js/welcome.js'])
</head>
<body>
    <header class="site-header">
        <div class="wrap">
            <a class="brand" href="{{ route('welcome') }}" aria-label="Relata">
                <svg width="32" height="32" viewBox="0 0 64 64" aria-hidden="true">
                    <rect width="64" height="64" rx="16" fill="var(--blue)"/>
                    <path d="M20 22 L44 22 L32 46 Z" fill="none" stroke="var(--ink)" stroke-width="3" stroke-linejoin="round"/>
                    <circle cx="20" cy="22" r="7" fill="var(--ink)"/>
                    <circle cx="44" cy="22" r="7" fill="var(--welcome-cream)"/>
                    <circle cx="32" cy="46" r="7" fill="var(--ink)"/>
                </svg>
                Relata
            </a>
            <div class="header-actions">
                <a class="btn btn-primary" href="{{ route('login') }}">Log in</a>
                <a class="btn btn-primary" href="{{ $primaryUrl }}">{{ $primaryLabel }}</a>
            </div>
        </div>
    </header>

    <main>
        <section class="hero" aria-labelledby="welcome-heading">
            <div class="wrap hero-grid">
                <div>
                    <p class="eyebrow">Printing shops · Ghana</p>
                    <h1 id="welcome-heading">Welcome to Relata</h1>
                    <p class="lead">Every print job has a clear customer, file, status, deadline and payment position — without scattered WhatsApp threads.</p>
                    <p class="helper">Built for photocopy shops, flyer printers, and designers who take orders on the phone or at the counter.</p>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="{{ $primaryUrl }}">Create your shop</a>
                        <a class="btn" href="#how">See how it works</a>
                    </div>
                </div>
                <aside class="mock" aria-label="Today preview">
                    <div class="mock-stats">
                        <div><strong>00</strong><span>Due today</span></div>
                        <div><strong>00</strong><span>Overdue</span></div>
                        <div><strong>00</strong><span>Ready</span></div>
                    </div>
                    <p class="caption">Today</p>
                    <div class="funnel" aria-hidden="true">
                        <div class="funnel-row"><span>New requests</span><i class="bar bar-1"></i></div>
                        <div class="funnel-row"><span>In production</span><i class="bar bar-2"></i></div>
                        <div class="funnel-row"><span>Ready</span><i class="bar bar-3"></i></div>
                        <div class="funnel-row"><span>Collected</span><i class="bar bar-4"></i></div>
                    </div>
                    <p class="caption caption-spaced">Payment position</p>
                    <div class="donut-block">
                        <div class="donut-wrap">
                            <svg class="donut" width="120" height="120" viewBox="0 0 120 120" aria-hidden="true">
                                <g transform="rotate(-90 60 60)">
                                    <circle cx="60" cy="60" r="51" fill="none" stroke="var(--accent)" stroke-width="18" stroke-dasharray="139.1 181.3" stroke-dashoffset="0" stroke-linecap="butt"/>
                                    <circle cx="60" cy="60" r="51" fill="none" stroke="var(--sky)" stroke-width="18" stroke-dasharray="96.8 223.6" stroke-dashoffset="-145.1" stroke-linecap="butt"/>
                                    <circle cx="60" cy="60" r="51" fill="none" stroke="var(--chart-2)" stroke-width="18" stroke-dasharray="66.5 253.9" stroke-dashoffset="-247.9" stroke-linecap="butt"/>
                                </g>
                            </svg>
                            <ul class="donut-legend">
                                <li><i class="swatch swatch-web"></i><span>Paid</span><span>00</span></li>
                                <li><i class="swatch swatch-referral"></i><span>Partial</span><span>00</span></li>
                                <li><i class="swatch swatch-social"></i><span>Unpaid</span><span>00</span></li>
                            </ul>
                        </div>
                    </div>
                </aside>
            </div>
        </section>

        <section class="trust" aria-label="What Relata covers">
            <div class="wrap trust-grid">
                <div class="fact">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3h18v4H3zM5 7v14h14V7"/><path d="M9 11h6M9 15h4"/></svg>
                    <span>Orders without customer logins</span>
                </div>
                <div class="fact">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l7 4v5c0 5-3.5 8-7 9-3.5-1-7-4-7-9V7z"/></svg>
                    <span>Each shop’s data stays private</span>
                </div>
                <div class="fact">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M9 18h6"/></svg>
                    <span>Works on phone and desktop</span>
                </div>
                <div class="fact">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19V5M8 19v-8M12 19V9M16 19v-5M20 19V7"/></svg>
                    <span>Starter works without paid messaging</span>
                </div>
            </div>
        </section>

        <section id="how" class="section" aria-labelledby="how-heading">
            <div class="wrap">
                <h2 id="how-heading">How it works</h2>
                <div class="steps">
                    <article>
                        <h3>1. Create your shop</h3>
                        <p>Sign up, name your branch, and get a public order link.</p>
                    </article>
                    <article>
                        <h3>2. Customers send jobs</h3>
                        <p>They enter name, phone, job details and files — no account.</p>
                    </article>
                    <article>
                        <h3>3. You confirm</h3>
                        <p>Review the request, confirm price and pickup time, record payment.</p>
                    </article>
                    <article>
                        <h3>4. Track to collection</h3>
                        <p>Status stays clear until the job is ready and collected.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section section-alt" aria-labelledby="features-heading">
            <div class="wrap">
                <h2 id="features-heading">What you can do</h2>
                <p class="section-lead">Practical tools for a busy print counter.</p>
                <div class="feature-grid">
                    @foreach ($features as [$eyebrow, $title, $body])
                        <article class="feature-card">
                            <p class="eyebrow">{{ $eyebrow }}</p>
                            <h3>{{ $title }}</h3>
                            <p>{{ $body }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="section cta" aria-labelledby="cta-heading">
            <div class="wrap">
                <h2 id="cta-heading">Open Relata for your shop</h2>
                <p>Create a shop account, finish the short setup, then share your order link with walk-ins and WhatsApp customers.</p>
                <a class="btn btn-primary" href="{{ $primaryUrl }}">Create your shop</a>
                <a class="btn" href="{{ route('login') }}">Log in</a>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="wrap">
            <p>Relata — customer relationship management for printing shops.</p>
        </div>
    </footer>
</body>
</html>
