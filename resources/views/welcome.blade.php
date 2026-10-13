@php
    $primaryLabel = $adminExists ? 'Log in' : 'Set up Relata';
    $primaryUrl = ($adminExists || ! \Illuminate\Support\Facades\Route::has('setup'))
        ? route('login')
        : route('setup');
    $features = [
        ['Sales', 'Leads', 'Capture and qualify people who might buy, from first enquiry through conversion.', 'funnel'],
        ['Sales', 'Accounts and contacts', 'Keep companies and the people who work there on one record.', 'building'],
        ['Sales', 'Opportunities', 'Move each deal through a stage path with probability that updates itself.', 'flag'],
        ['Service', 'Cases', 'Track customer issues by status, origin, and priority.', 'headset'],
        ['Service', 'Tasks and calendar', 'Plan work and meetings against the records they belong to.', 'calendar'],
        ['Analytics', 'Reports and dashboards', 'Read pre-built reports and arrange them on a dashboard.', 'chart'],
        ['Find', 'Global search', 'Search leads, accounts, contacts, opportunities, and cases together.', 'search'],
        ['Access', 'Roles and access', 'Five roles decide who can see and change each kind of record.', 'shield'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Relata') }}</title>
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
            <a class="btn btn-primary" href="{{ $primaryUrl }}">{{ $primaryLabel }}</a>
        </div>
    </header>

    <main>
        <section class="hero" aria-labelledby="welcome-heading">
            <div class="wrap hero-grid">
                <div>
                    <p class="eyebrow">Sales and service</p>
                    <h1 id="welcome-heading">Welcome to Relata</h1>
                    <p class="lead">Every relationship, in one place. Work leads, accounts, deals, and cases without leaving the record they belong to.</p>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="{{ $primaryUrl }}">{{ $primaryLabel }}</a>
                        <a class="btn btn-outline" href="#features">See what you can do</a>
                    </div>
                    <p class="helper">
                        @if ($adminExists)
                            An administrator account already exists. Sign in to continue.
                        @else
                            No administrator account exists yet. Set up Relata before the team signs in.
                        @endif
                    </p>
                </div>
                <div class="mock" role="img" aria-label="Illustration of the home dashboard with placeholder figures">
                    <div class="mock-tabs" aria-hidden="true">
                        <span class="is-active">Home</span>
                        <span>Leads</span>
                        <span>Opportunities</span>
                    </div>
                    <div class="stats" aria-hidden="true">
                        <div class="stat"><strong>00</strong><span>New leads</span></div>
                        <div class="stat"><strong>00</strong><span>Open deals</span></div>
                        <div class="stat"><strong>00</strong><span>Open cases</span></div>
                    </div>
                    <div class="mock-body">
                        <div>
                            <p class="mock-label">Pipeline</p>
                            <div class="funnel" aria-hidden="true">
                                <div class="funnel-row"><span>Qualification</span><span class="bar bar-1"></span></div>
                                <div class="funnel-row"><span>Proposal</span><span class="bar bar-2"></span></div>
                                <div class="funnel-row"><span>Negotiation</span><span class="bar bar-3"></span></div>
                                <div class="funnel-row"><span>Closed Won</span><span class="bar bar-4"></span></div>
                            </div>
                        </div>
                        <div class="donut-block">
                            <p class="mock-title">Revenue by source</p>
                            <div class="donut-wrap">
                                <svg class="donut" width="120" height="120" viewBox="0 0 120 120" aria-hidden="true">
                                    <g fill="none" stroke-width="18" transform="rotate(-90 60 60)">
                                        <circle cx="60" cy="60" r="51" stroke="var(--accent)" stroke-dasharray="139.1 181.3"/>
                                        <circle cx="60" cy="60" r="51" stroke="var(--sky)" stroke-dasharray="96.8 223.6" stroke-dashoffset="-145.1"/>
                                        <circle cx="60" cy="60" r="51" stroke="var(--chart-2)" stroke-dasharray="66.5 253.9" stroke-dashoffset="-247.9"/>
                                    </g>
                                </svg>
                                <ul class="donut-legend">
                                    <li><i class="swatch swatch-web"></i><span>Web</span><span>00</span></li>
                                    <li><i class="swatch swatch-referral"></i><span>Referral</span><span>00</span></li>
                                    <li><i class="swatch swatch-social"></i><span>Social</span><span>00</span></li>
                                </ul>
                            </div>
                        </div>
                        <div class="cases" aria-hidden="true">
                            <div class="case-row"><span><i class="dot dot-high"></i> Priority high</span><span>00</span></div>
                            <div class="case-row"><span><i class="dot dot-med"></i> Priority medium</span><span>00</span></div>
                            <div class="case-row"><span><i class="dot dot-low"></i> Priority low</span><span>00</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="trust" aria-label="What Relata covers">
            <div class="wrap trust-grid">
                @foreach ([
                    ['funnel', 'Leads to deals in one place'],
                    ['shield', 'Role-based access'],
                    ['devices', 'Works on phone and desktop'],
                    ['chart', 'Reports and dashboards'],
                ] as [$icon, $fact])
                    <div class="fact">
                        @if ($icon === 'funnel')
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 3H2l8 9.46V19l4 2v-8.54z"/></svg>
                        @elseif ($icon === 'shield')
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg>
                        @elseif ($icon === 'devices')
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="14" height="10" rx="2"/><path d="M6 18h6M9 14v4"/><rect x="16" y="8" width="6" height="12" rx="1.5"/></svg>
                        @else
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9M13 17V5M8 17v-3"/></svg>
                        @endif
                        <p>{{ $fact }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="section how" aria-labelledby="how-heading" data-reveal>
            <div class="wrap">
                <h2 id="how-heading">How it works</h2>
                <div class="steps">
                    <article class="card">
                        <div class="step-no" aria-hidden="true">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--welcome-cream)" stroke-width="2" stroke-linecap="round"><path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="3"/><path d="M19 8v6M16 11h6"/></svg>
                        </div>
                        <h3>1. Add a lead</h3>
                        <p>Record the person and company, then work the lead until it is ready to convert.</p>
                    </article>
                    <article class="card">
                        <div class="step-no" aria-hidden="true">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--welcome-cream)" stroke-width="2" stroke-linecap="round"><path d="M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="3"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </div>
                        <h3>2. Keep the account</h3>
                        <p>Conversion creates the account and contact, and can open an opportunity.</p>
                    </article>
                    <article class="card">
                        <div class="step-no" aria-hidden="true">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--welcome-cream)" stroke-width="2" stroke-linecap="round"><path d="M4 19V10M10 19V5M16 19v-7M22 19H2"/></svg>
                        </div>
                        <h3>3. Read the result</h3>
                        <p>Reports and dashboards show the pipeline, cases, and work that is due.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section features" id="features" aria-labelledby="features-heading" data-reveal>
            <div class="wrap">
                <h2 id="features-heading">What you can do</h2>
                <p class="intro">The same areas you use after you sign in.</p>
                <div class="feature-grid">
                    @foreach ($features as [$tag, $title, $text, $icon])
                        <article class="card">
                            <div class="tile" aria-hidden="true">
                                @if ($icon === 'funnel')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 4h18l-7 8v6l-4 2v-8z"/></svg>
                                @elseif ($icon === 'building')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 20h16M6 20V6h8v14M14 10h4v10"/><path d="M9 9h2M9 13h2"/></svg>
                                @elseif ($icon === 'flag')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 21V4M5 4h10l-2 4 2 4H5"/></svg>
                                @elseif ($icon === 'headset')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 13a8 8 0 0 1 16 0"/><path d="M4 13v4a2 2 0 0 0 2 2h1v-6H6a2 2 0 0 0-2 2zM20 13v4a2 2 0 0 1-2 2h-1v-6h1a2 2 0 0 1 2 2z"/></svg>
                                @elseif ($icon === 'calendar')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16M9 15l2 2 4-4"/></svg>
                                @elseif ($icon === 'chart')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 19V10M10 19V5M16 19v-7M22 19H2"/></svg>
                                @elseif ($icon === 'search')
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="6"/><path d="M20 20l-3.5-3.5"/></svg>
                                @else
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 3l8 4v6c0 5-3.5 7.5-8 8-4.5-.5-8-3-8-8V7z"/><circle cx="12" cy="12" r="2"/></svg>
                                @endif
                            </div>
                            <p class="tag">{{ $tag }}</p>
                            <h3>{{ $title }}</h3>
                            <p>{{ $text }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="section pipeline" aria-labelledby="pipeline-heading" data-reveal>
            <div class="wrap split">
                <div>
                    <h2 id="pipeline-heading">Follow every deal from first contact to close</h2>
                    <p class="intro">Stage changes store history, and probability follows the stage.</p>
                </div>
                <div>
                    <div class="stages" role="img" aria-label="Opportunity stages from Qualification through Closed Won and Closed Lost">
                        <span class="stage is-done">Qualification</span>
                        <span class="stage is-done">Meeting Scheduled</span>
                        <span class="stage is-current">Proposal</span>
                        <span class="stage">Negotiation</span>
                        <span class="stage is-won">Closed Won</span>
                        <span class="stage">Closed Lost</span>
                    </div>
                    <p class="caption caption-spaced">Probability updates automatically</p>
                    <div class="probs" aria-hidden="true">
                        <span>10%</span><span>20%</span><span>65%</span><span>80%</span><span>100%</span><span>0%</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="closing" aria-labelledby="close-heading">
            <div class="wrap">
                <h2 id="close-heading">Open Relata</h2>
                <p class="helper">Use the same sign-in as the rest of the CRM.</p>
                <p style="margin-top:1rem"><a class="btn btn-primary" href="{{ $primaryUrl }}">{{ $primaryLabel }}</a></p>
            </div>
        </section>
    </main>
</body>
</html>
