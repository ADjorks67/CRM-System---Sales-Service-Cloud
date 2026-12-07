<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Relata SaaS plan catalogue (server-trusted)
    |--------------------------------------------------------------------------
    |
    | Prices and checkout availability are resolved from the plans table after
    | seeding from these defaults. Never trust browser-submitted prices.
    |
    */

    'plans' => [
        'starter' => [
            'name' => 'Starter',
            'tier' => 'starter',
            'price_ghs' => env('RELATA_STARTER_PRICE_GHS', 60),
            'currency' => env('RELATA_BILLING_CURRENCY', 'GHS'),
            'billing_interval' => 'monthly',
            'branch_limit' => 1,
            'storage_limit_gb' => 5,
            // Orders are unlimited on every plan; the column is unused.
            // Non-owner seats only; owner is not counted against staff_limit.
            'staff_limit' => (int) env('RELATA_STARTER_STAFF_LIMIT', env('RELATA_ASSISTANT_LIMIT', 2)),
            'checkout_enabled' => true,
            'features' => [
                'one_branch',
                'public_orders',
                'artwork_uploads',
                'manual_payments',
                'tracking',
                'whatsapp',
                'basic_dashboard',
            ],
        ],
        'growth' => [
            'name' => 'Growth',
            'tier' => 'growth',
            'price_ghs' => env('RELATA_GROWTH_PRICE_GHS', 300),
            'currency' => env('RELATA_BILLING_CURRENCY', 'GHS'),
            'billing_interval' => 'monthly',
            'branch_limit' => (int) env('RELATA_GROWTH_BRANCH_LIMIT', 10),
            'storage_limit_gb' => 25,
            'staff_limit' => (int) env('RELATA_GROWTH_STAFF_LIMIT', 25),
            'checkout_enabled' => true,
            'features' => [
                'extra_branches',
                'formal_quotations',
                'invoices',
                'staff_roles',
                'advanced_reports',
                'controlled_email',
                'job_assignment',
                'role_dashboards',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Growth customer emails
    |--------------------------------------------------------------------------
    |
    | Per-shop daily cap for controlled customer emails (quotation, proof,
    | ready, receipt, payment confirmed). Sends beyond the cap are skipped
    | and logged.
    |
    */

    'customer_emails' => [
        'daily_cap' => (int) env('RELATA_CUSTOMER_EMAILS_DAILY_CAP', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public contact details
    |--------------------------------------------------------------------------
    |
    | Single source for the support inbox, WhatsApp line and display name
    | used on the landing page, legal pages, footers and error pages.
    | WhatsApp must be international digits only (e.g. 233501234567) — it
    | is used to build wa.me links. Leave values empty to hide them.
    |
    */

    'contact' => [
        'display_name' => env('RELATA_CONTACT_NAME', 'Relata Support'),
        'email' => env('RELATA_SUPPORT_EMAIL'),
        'whatsapp' => env('RELATA_WHATSAPP'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Growth plan availability
    |--------------------------------------------------------------------------
    |
    | When false, the Growth plan is presented as "coming soon" and cannot be
    | checked out. Set GROWTH_ENABLED=true once Growth checkout is live.
    |
    */

    'growth_enabled' => (bool) env('GROWTH_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Legal document versions
    |--------------------------------------------------------------------------
    |
    | Bump the version (and updated_on date) whenever the Terms or Privacy
    | text changes. Shop users who accepted an older version are asked to
    | accept again on their next visit.
    |
    */

    'legal' => [
        'terms' => [
            'version' => env('RELATA_TERMS_VERSION', '1.0'),
            'updated_on' => env('RELATA_TERMS_UPDATED_ON', '2026-01-15'),
        ],
        'privacy' => [
            'version' => env('RELATA_PRIVACY_VERSION', '1.0'),
            'updated_on' => env('RELATA_PRIVACY_UPDATED_ON', '2026-01-15'),
        ],
    ],

    'billing' => [
        'callback_route' => 'billing.callback',
        'period_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Starter staff and branch add-ons (CR v0.3)
    |--------------------------------------------------------------------------
    */

    /** @deprecated Prefer plans.staff_limit synced from PlanCatalog. */
    'assistant_limit' => (int) env('RELATA_STARTER_STAFF_LIMIT', env('RELATA_ASSISTANT_LIMIT', 2)),

    'extra_branch_price_ghs' => (int) env('RELATA_EXTRA_BRANCH_PRICE_GHS', 30),

    /** Max paid extra branches on Starter (1 included + this many). */
    'starter_extra_branch_limit' => (int) env('RELATA_STARTER_EXTRA_BRANCH_LIMIT', 2),

    /** @deprecated Prefer plans.staff_limit synced from PlanCatalog. */
    'growth_staff_limit' => (int) env('RELATA_GROWTH_STAFF_LIMIT', 25),

    /*
    |--------------------------------------------------------------------------
    | Growth per-branch staff allowances and priced extras
    |--------------------------------------------------------------------------
    |
    | Allowances are calculated independently per live branch. Unused seats
    | never pool across branches. Extra prices for managers, cashiers, and
    | shop assistants stay null until product policy approves them.
    |
    */

    'growth' => [
        'extra_branch_price_ghs' => (int) env('RELATA_EXTRA_BRANCH_PRICE_GHS', 30),
        'per_branch' => [
            'allowances' => [
                'branch_manager' => (int) env('RELATA_GROWTH_MANAGER_PER_BRANCH', 1),
                'designer' => (int) env('RELATA_GROWTH_DESIGNER_PER_BRANCH', 5),
                'production' => (int) env('RELATA_GROWTH_PRODUCTION_PER_BRANCH', 5),
                'cashier' => (int) env('RELATA_GROWTH_CASHIER_PER_BRANCH', 3),
            ],
            'extra_prices_ghs' => [
                'designer' => (int) env('RELATA_GROWTH_EXTRA_DESIGNER_PRICE_GHS', 20),
                'production' => (int) env('RELATA_GROWTH_EXTRA_PRODUCTION_PRICE_GHS', 20),
                // null / omit = no additional charge until approved
                'branch_manager' => env('RELATA_GROWTH_EXTRA_MANAGER_PRICE_GHS'),
                'cashier' => env('RELATA_GROWTH_EXTRA_CASHIER_PRICE_GHS'),
                'shop_assistant' => env('RELATA_GROWTH_EXTRA_ASSISTANT_PRICE_GHS'),
            ],
        ],
    ],

];
