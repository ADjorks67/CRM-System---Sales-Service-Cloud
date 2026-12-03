# Relata

Relata is a SaaS CRM designed specifically for printing shops. It helps shop owners and staff manage customers, orders, artwork, production, payments, deadlines, and collections in one workspace.

## Features

- Customer records and order intake, including artwork and job details.
- Order status, production, deadlines, payment records, and collections.
- Shop operations including branches, team access, insights, quotations, invoices, and subscription billing.
- Additional CRM workflows for leads, accounts, contacts, opportunities, cases, tasks, calendar events, reports, and dashboards.
- Public order request and tracking experiences for a shop's customers.

Available features vary by role and subscription plan.

## Intended users

Printing-shop owners and staff use Relata to manage customer and shop work. Customers can submit order requests and track progress without creating a Relata account.

## Technology

- PHP 8.3+ and Laravel 13
- PostgreSQL
- Blade templates, HTML, CSS, and vanilla JavaScript
- Vite and Tailwind CSS for frontend assets
- Pest for automated tests

## Local development

### Prerequisites

- PHP 8.3 or later and Composer
- Node.js and npm
- A running PostgreSQL server and a database/user configured for the application

### Setup

In PowerShell, from the project directory:

```powershell
Copy-Item .env.example .env
```

Edit `.env` and set `APP_URL` and the PostgreSQL connection values (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`) for your local environment. The example uses PostgreSQL on `127.0.0.1:5432` with database `crm_database`.

Then install dependencies, create the application key, build frontend assets, and run migrations:

```powershell
composer install
php artisan key:generate
npm install --ignore-scripts
npm run build
php artisan migrate
```

Do not commit `.env` or put production credentials in source control.

### Production environment

For `APP_ENV=production`, serve the app over HTTPS and set in `.env`:

```dotenv
APP_DEBUG=false
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
```

`SESSION_SECURE_COOKIE=true` keeps session cookies off plain-HTTP requests and `SESSION_ENCRYPT=true` encrypts session payloads at rest. On startup the app logs a warning if `APP_DEBUG` is on or secure cookies are off in production.

### Run the application

Run the app, queue listener, and Vite development server together:

```powershell
composer run dev
```

Alternatively, run `php artisan serve`, `php artisan queue:listen --tries=1 --timeout=0`, and `npm run dev` in separate terminals. The application is served locally by Laravel; use the URL printed by `php artisan serve`.

### Database changes

Create and apply migrations using Artisan. For a fresh local database, run:

```powershell
php artisan migrate
```

## Automated tests

The test environment is configured in `phpunit.xml` to use PostgreSQL database `crm_testing` on port `5432`. Create/configure that test database and its credentials before running the suite.

Run the automated tests with either command:

```powershell
php artisan test
```

or:

```powershell
composer test
```

The Composer test script clears Laravel's configuration cache before running the tests.
