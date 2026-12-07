@php
    $registerUrl = route('register.shop');
    $loginUrl = route('login');
    $relataContact = config('relata.contact');
    $contactEmail = $relataContact['email'] ?? null;
    $contactWhatsapp = preg_replace('/\D+/', '', (string) ($relataContact['whatsapp'] ?? ''));
    $contactConfigured = filled($contactEmail) || filled($contactWhatsapp);
    $growthEnabled = (bool) config('relata.growth_enabled', false);
    $features = [
        [
            'title' => 'Customer Order Requests',
            'body' => 'Customers submit printing requests through a shop-specific link or QR code without creating an account.',
            'icon' => 'link',
        ],
        [
            'title' => 'Customer Management',
            'body' => 'Keep customer details, previous orders, and order history organised by phone and name.',
            'icon' => 'users',
        ],
        [
            'title' => 'Artwork and File Management',
            'body' => 'Associate uploaded artwork and supporting files with the correct printing job while keeping files private.',
            'icon' => 'file',
        ],
        [
            'title' => 'Order Tracking',
            'body' => 'Track each job from new request through production to completion with a clear status history.',
            'icon' => 'track',
        ],
        [
            'title' => 'Deadlines and Daily Planning',
            'body' => 'See orders due today, upcoming deadlines, urgent jobs, and overdue work on the Today board.',
            'icon' => 'calendar',
        ],
        [
            'title' => 'Quotations and Payments',
            'body' => 'Record agreed prices, deposits, cash or MoMo payments, and outstanding balances. Relata does not hold shop funds.',
            'icon' => 'payment',
        ],
        [
            'title' => 'Design Approval',
            'body' => 'Upload artwork proofs for customer approval on the tracking page and keep track of revision responses.',
            'icon' => 'proof',
        ],
        [
            'title' => 'Collection and Business Reports',
            'body' => 'Identify jobs ready for collection and review useful order and payment summaries for your shop.',
            'icon' => 'report',
        ],
    ];
    $steps = [
        [
            'title' => 'Set Up Your Shop',
            'body' => 'Create your Relata account and enter your printing shop’s details, hours, and MoMo instructions.',
            'image' => 'images/welcome/step-setup.jpg',
            'alt' => 'Printing shop counter ready for digital order setup',
        ],
        [
            'title' => 'Share Your Order Link',
            'body' => 'Display your QR code or share your shop’s order link so customers can submit printing requests.',
            'image' => 'images/welcome/step-share-link.jpg',
            'alt' => 'Customer scanning a QR code to place a print order',
        ],
        [
            'title' => 'Manage Every Job',
            'body' => 'Review requests, confirm prices, organise artwork, manage deadlines, and track production.',
            'image' => 'images/welcome/step-manage.jpg',
            'alt' => 'Print operator reviewing artwork and job details',
        ],
        [
            'title' => 'Complete and Collect',
            'body' => 'Record payments, mark jobs ready for collection, and keep customer order history in one place.',
            'image' => 'images/welcome/step-collect.jpg',
            'alt' => 'Finished printed materials ready for customer collection',
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ config('app.name', 'Relata') }} — CRM for printing shops in Ghana</title>
    <meta name="description" content="Relata helps printing shops manage customers, orders, artwork, deadlines, payments, and collections in one place.">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/welcome.css', 'resources/js/welcome.js'])
</head>
<body class="welcome-page">
    <a class="skip-link" href="#home">Skip to content</a>

    <header class="site-header" data-welcome-header>
        <div class="wrap header-inner">
            <a class="brand" href="#home" aria-label="Relata home">
                <x-logo size="sm" theme="dark" />
            </a>

            <button
                type="button"
                class="nav-toggle"
                data-nav-toggle
                aria-controls="welcome-nav"
                aria-expanded="false"
            >
                <span class="nav-toggle-bars" aria-hidden="true"></span>
                <span class="visually-hidden">Menu</span>
            </button>

            <nav id="welcome-nav" class="site-nav" data-welcome-nav aria-label="Primary">
                <ul class="nav-list">
                    <li><a href="#home">Home</a></li>
                    <li><a href="#about">About</a></li>
                    <li><a href="#features">Features</a></li>
                    <li><a href="#how-it-works">How It Works</a></li>
                    <li><a href="#pricing">Pricing</a></li>
                    <li><a href="#contact">Contact</a></li>
                </ul>
                <div class="nav-actions">
                    <a class="btn btn-ghost" href="{{ $loginUrl }}">Login</a>
                    <a class="btn btn-primary" href="{{ $registerUrl }}">Get Started</a>
                </div>
            </nav>
        </div>
    </header>

    <main>
        <section id="home" class="hero section-anchor" aria-labelledby="welcome-heading">
            <div class="wrap hero-grid">
                <div class="hero-copy">
                    <p class="eyebrow">Printing shops · Ghana</p>
                    <h1 id="welcome-heading">Every Printing Order. Every Customer. Everything in One Place.</h1>
                    <p class="lead">Relata helps printing shops manage customer requests, artwork, quotations, deadlines, payments, and collections from one organised workspace. Spend less time searching through WhatsApp messages and more time getting printing jobs completed.</p>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="{{ $registerUrl }}">Get Started Now</a>
                        <a class="btn btn-secondary" href="#features">Explore Features</a>
                    </div>
                </div>

                <div class="hero-visual">
                    <figure class="hero-photo">
                        <img
                            src="{{ asset('images/welcome/hero-print-shop.jpg') }}"
                            alt="Modern printing shop with a large-format printer producing colourful posters"
                            width="960"
                            height="640"
                        >
                    </figure>
                    <aside class="today-preview" aria-label="Illustrative Relata Today preview">
                        <div class="preview-badge">Preview · illustrative only</div>
                        <p class="preview-title">Today</p>
                        <p class="preview-sub">What needs attention in your shop</p>
                        <div class="preview-stats">
                            <div><strong>0</strong><span>Due today</span></div>
                            <div><strong>0</strong><span>Overdue</span></div>
                            <div><strong>0</strong><span>Awaiting approval</span></div>
                            <div><strong>0</strong><span>Ready for collection</span></div>
                            <div><strong>GH₵ 0.00</strong><span>Outstanding balances</span></div>
                        </div>
                        <ul class="preview-list">
                            <li><span>New requests</span><span>Review &amp; confirm price</span></li>
                            <li><span>In production</span><span>Track deadline</span></li>
                            <li><span>Ready</span><span>Notify for collection</span></li>
                        </ul>
                    </aside>
                </div>
            </div>
        </section>

        <section id="about" class="section section-anchor" aria-labelledby="about-heading">
            <div class="wrap about-grid">
                <div>
                    <p class="eyebrow">About Relata</p>
                    <h2 id="about-heading">Built for the Way Printing Shops Work</h2>
                    <p class="section-lead">Printing businesses often manage requests, artwork, customer details, prices, and deadlines across scattered WhatsApp conversations, phone calls, and handwritten notes. Relata brings that work into one shop workspace designed for Ghana’s print counters.</p>
                    <ul class="check-list">
                        <li>Who placed each order</li>
                        <li>What the customer needs printed</li>
                        <li>Which files belong to the job</li>
                        <li>What price was agreed</li>
                        <li>When the order is due</li>
                        <li>Whether artwork has been approved</li>
                        <li>Whether payment or collection is outstanding</li>
                    </ul>
                </div>
                <figure class="about-photo">
                    <img
                        src="{{ asset('images/welcome/about-print-work.jpg') }}"
                        alt="Printing professional checking flyers and business cards at a workshop table"
                        width="720"
                        height="540"
                        loading="lazy"
                    >
                </figure>
            </div>
        </section>

        <section id="features" class="section section-alt section-anchor" aria-labelledby="features-heading">
            <div class="wrap">
                <p class="eyebrow">Features</p>
                <h2 id="features-heading">Everything your print counter needs to stay organised</h2>
                <p class="section-lead">Practical tools for walk-ins, WhatsApp orders, and busy production days — without claiming integrations that are not live yet.</p>
                <div class="feature-grid">
                    @foreach ($features as $feature)
                        <article class="feature-card">
                            <span class="feature-icon" aria-hidden="true">
                                @include('welcome.partials.feature-icon', ['name' => $feature['icon']])
                            </span>
                            <h3>{{ $feature['title'] }}</h3>
                            <p>{{ $feature['body'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="how-it-works" class="section section-anchor" aria-labelledby="how-heading">
            <div class="wrap">
                <p class="eyebrow">How it works</p>
                <h2 id="how-heading">From shop setup to collection in four steps</h2>
                <div class="steps-grid">
                    @foreach ($steps as $index => $step)
                        <article class="step-card">
                            <figure class="step-photo">
                                <img
                                    src="{{ asset($step['image']) }}"
                                    alt="{{ $step['alt'] }}"
                                    width="480"
                                    height="320"
                                    loading="lazy"
                                >
                            </figure>
                            <p class="step-number">Step {{ $index + 1 }}</p>
                            <h3>{{ $step['title'] }}</h3>
                            <p>{{ $step['body'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="pricing" class="section section-alt section-anchor" aria-labelledby="pricing-heading">
            <div class="wrap">
                <p class="eyebrow">Pricing</p>
                <h2 id="pricing-heading">Simple plans for printing shops</h2>
                <p class="section-lead">Starter pricing below is provisional while we finalise commercial terms. Creating a shop account does not charge a card today.</p>
                <div class="pricing-grid">
                    <article class="price-card price-card-featured">
                        <p class="price-label">Starter</p>
                        <p class="price-amount">GH₵ {{ number_format((float) config('relata.plans.starter.price_ghs', 60), 2) }}<span> / month</span></p>
                        <p class="price-note">For small printing shops getting organised</p>
                        <ul class="price-list">
                            <li>1 branch</li>
                            <li>Online order link and QR code</li>
                            <li>Customer files and voice notes</li>
                            <li>Order tracking page for your customers</li>
                            <li>Cash and Mobile Money payments</li>
                            <li>Receipts</li>
                            <li>WhatsApp sharing</li>
                            <li>Daily dashboard and basic insights</li>
                            <li>Owner + 1 assistant</li>
                            <li>Unlimited orders</li>
                            <li>5 GB file storage</li>
                        </ul>
                        <a class="btn btn-primary" href="{{ $registerUrl }}">Get Started</a>
                    </article>
                    @if ($growthEnabled)
                        <article class="price-card">
                            <p class="price-label">Growth</p>
                            <p class="price-amount">GH₵ {{ number_format((float) config('relata.plans.growth.price_ghs', 300), 2) }}<span> / month</span></p>
                            <p class="price-note">For expanding shops with more staff and branches</p>
                            <ul class="price-list">
                                <li>Everything in Starter</li>
                                <li>Up to 10 branches</li>
                                <li>Up to 25 staff with role-based access</li>
                                <li>Formal quotations and invoices</li>
                                <li>Advanced reports and job assignment</li>
                                <li>25 GB file storage</li>
                            </ul>
                            <a class="btn btn-secondary" href="{{ $registerUrl }}">Get Started</a>
                        </article>
                    @else
                        <article class="price-card">
                            <p class="price-label">Growth</p>
                            <p class="price-amount">Coming soon</p>
                            <p class="price-note">For expanding shops: more branches and staff, quotations, invoices and advanced reports.</p>
                            <a class="btn btn-secondary" href="#contact">Contact us</a>
                        </article>
                    @endif
                </div>
            </div>
        </section>

        <section id="get-started" class="section cta-band section-anchor" aria-labelledby="cta-heading">
            <div class="wrap cta-inner">
                <h2 id="cta-heading">Ready to Bring Your Printing Shop Together?</h2>
                <p>Start organising customer requests, printing jobs, artwork, deadlines, and payments in one place.</p>
                <a class="btn btn-primary" href="{{ $registerUrl }}">Get Started Now</a>
            </div>
        </section>

        <section id="contact" class="section section-anchor" aria-labelledby="contact-heading">
            <div class="wrap">
                <p class="eyebrow">Contact</p>
                <h2 id="contact-heading">Talk to us</h2>
                <p class="section-lead">Questions about Relata, or want to try it in your print shop? We're based in Accra and reply on WhatsApp fastest.</p>

                @if ($contactConfigured)
                    <div class="contact-cards">
                        @if (filled($contactWhatsapp))
                            <div class="contact-card">
                                <h3>WhatsApp</h3>
                                <p>The fastest way to reach us — message us directly and we'll reply soon.</p>
                                <a class="btn btn-primary" href="https://wa.me/{{ $contactWhatsapp }}?text={{ rawurlencode("Hi, I'd like to know more about Relata.") }}" target="_blank" rel="noopener">Message us on WhatsApp</a>
                            </div>
                        @endif
                        @if (filled($contactEmail))
                            <div class="contact-card">
                                <h3>Email</h3>
                                <p>Prefer email? Send us a message and we'll get back to you.</p>
                                <p class="contact-email" id="contact-email-address">{{ $contactEmail }}</p>
                                <div class="contact-card-actions">
                                    <a class="btn btn-secondary" href="https://mail.google.com/mail/?view=cm&to={{ urlencode($contactEmail) }}&su=Relata%20enquiry" target="_blank" rel="noopener">Email us</a>
                                    <button type="button" class="btn btn-ghost" data-copy-email
                                            data-copy-value="{{ $contactEmail }}"
                                            data-copy-target="#contact-email-address">Copy email address</button>
                                </div>
                                <a class="contact-mailto" href="mailto:{{ $contactEmail }}">Open in my mail app</a>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="contact-panel">
                        <p class="config-note">Contact details are not configured yet. Set <code>RELATA_SUPPORT_EMAIL</code> or <code>RELATA_WHATSAPP</code> in the environment to show them on this page.</p>
                        <a class="btn btn-secondary" href="{{ $registerUrl }}">Create your shop account</a>
                    </div>
                @endif
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="wrap footer-grid">
            <div>
                <a class="brand brand-footer" href="#home" aria-label="Relata home">
                    <x-logo size="sm" theme="dark" />
                </a>
                <p class="footer-blurb">Relata is a CRM for printing shops — customers, artwork, deadlines, payments, and collections in one organised workspace.</p>
            </div>
            <div>
                <p class="footer-heading">Explore</p>
                <ul class="footer-links">
                    <li><a href="#about">About</a></li>
                    <li><a href="#features">Features</a></li>
                    <li><a href="#how-it-works">How It Works</a></li>
                    <li><a href="#pricing">Pricing</a></li>
                    <li><a href="#contact">Contact</a></li>
                </ul>
            </div>
            <div>
                <p class="footer-heading">Account</p>
                <ul class="footer-links">
                    <li><a href="{{ $loginUrl }}">Login</a></li>
                    <li><a href="{{ $registerUrl }}">Get Started</a></li>
                    <li><a href="{{ route('legal.privacy') }}">Privacy</a></li>
                    <li><a href="{{ route('legal.terms') }}">Terms</a></li>
                    <li><a href="{{ route('legal.data-requests') }}">Data requests</a></li>
                    <li><a href="#contact">Contact</a></li>
                </ul>
            </div>
        </div>
        <div class="wrap footer-bottom">
            <p>&copy; {{ now()->year }} {{ config('app.name', 'Relata') }} · Accra, Ghana</p>
        </div>
    </footer>
</body>
</html>
