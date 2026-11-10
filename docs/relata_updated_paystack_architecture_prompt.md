# Relata --- SaaS Plans, Paystack Checkout, Feature Locks, Dashboard and System Report

## Purpose

Audit and complete the existing Relata Laravel application, a
multi-tenant CRM for printing shops. Preserve existing work and data. Do
not rebuild unnecessarily. Implement in small, testable layers.

## Critical Architecture Principles

-   A shop's selection of a plan is not proof of payment or permission
    to use paid features.
-   Only verified successful payment may activate a paid subscription.
-   Paystack subscription payments (shops paying Relata) must be
    separate from printing-order payments (customers paying shops by
    cash/MoMo or future shop payment integrations).
-   Webhook processing must be signature-verified, idempotent, and safe
    to retry.
-   Every tenant-owned query, file access, dashboard endpoint, and
    polling endpoint must enforce tenant isolation and authorization.
-   Repeated onboarding or payment retries must not create duplicate
    tenant/company records.
-   Never claim functionality is complete unless it is implemented and
    tested.

## Phase 1 --- Audit the Existing Application

Inspect and map: - User, tenant/company, branch, plan, subscription,
payment, order, and customer models. - Existing and pending
migrations. - Routes, controllers, middleware, policies, services, jobs,
and event/listener handling. - Signup, onboarding, dashboard, order,
upload, quotation, and payment workflows. - Paystack integration and
webhook/callback routes, if any. - Blade templates, CSS, vanilla
JavaScript, polling endpoints, and authorization checks. - Actual
database driver, database name, host, and environment without revealing
credentials.

Produce an audit summary before schema changes. Identify which
subscription fields and tables already exist so the agent does not
create duplicate columns or incompatible parallel systems.

## Phase 2 --- Subscription Schema (After Audit)

Design the smallest compatible schema change based on the existing
architecture. Do not blindly add columns if equivalent fields or a
subscription table already exist.

The data model must represent, using appropriate enums/constants and
constraints: - `plan_tier`: `starter` or `growth`. -
`subscription_status`: at minimum `pending`, `active`, and `past_due`,
plus appropriate `cancelled`, `expired`, or `failed` states if needed. -
`paystack_reference` (or a separate transaction table if that is a
better fit). - Tenant/company association. - Configured plan amount and
currency for the transaction, so the paid amount can be verified against
the correct checkout attempt. - Subscription period/start/end dates
where required by the actual billing model. -
Idempotency/processed-event records so repeated Paystack webhooks cannot
activate or extend a subscription twice.

Prefer a dedicated subscription and/or payment transaction table if that
fits the current schema better than adding all billing concerns directly
to the tenant row. Preserve history; do not overwrite transaction
history when retrying checkout. Add appropriate indexes, unique
constraints, foreign keys, and state-transition rules.

Before migrations: 1. Explain proposed changes. 2. Verify the intended
development database target. 3. Confirm that the migration does not
reset, drop, truncate, or delete existing data. 4. Do not execute
migrations against an unverified database or use `--force` merely to
bypass environment protection.

## Phase 3 --- Paystack Checkout and Secure Webhooks

### Checkout

1.  Owner selects a configured plan.
2.  Backend loads plan price, currency, interval, and identifier from
    trusted server-side configuration/database records.
3.  Reuse the existing tenant/company during checkout retries; do not
    create duplicate tenant records.
4.  Create a distinct pending checkout/transaction record for each
    attempt.
5.  Initialize Paystack transaction server-side using secret credentials
    from environment configuration.
6.  Redirect to the authorization URL returned by Paystack.
7.  Use Paystack test mode/test credentials in development; never
    trigger live transactions in tests.

Starter price `GH₵60/month` is provisional and configurable. Growth
price must be explicitly configured before its checkout is enabled. If
Growth pricing is not configured, show that the plan is not yet
available for purchase and disable checkout.

### Webhook is the source of truth

-   Build a dedicated Paystack webhook endpoint using Paystack's current
    official signature-validation method.
-   Verify the signature against the raw request body and secret key
    exactly as specified by Paystack's current documentation.
-   Reject invalid signatures and do not process their payloads.
-   Validate event type, transaction reference, amount, currency,
    status, expected tenant/company, plan, and checkout record.
-   Where required, independently verify the transaction with Paystack's
    server-side verification endpoint before activation.
-   Use database transactions, unique event/reference constraints, and
    idempotent processing so duplicate/replayed webhooks cannot activate
    a subscription or extend its period twice.
-   A valid webhook must not activate the wrong tenant or wrong plan.
-   If the browser redirect succeeds before the webhook arrives, show a
    pending-verification state and check the server-side subscription
    status; do not trust redirect query parameters.
-   If the owner closes the browser after payment, the webhook must
    still be able to update the subscription.
-   Handle pending, failed, abandoned, cancelled, delayed, duplicate,
    invalid-signature, amount/currency mismatch, and out-of-order events
    safely.
-   Record enough audit information to investigate state transitions
    without storing secrets or unnecessary sensitive payment data.
-   Keep subscription payment events completely separate from
    printing-order manual payment records.

Do not assume automatic monthly recurring billing exists unless it is
actually implemented using Paystack's supported mechanism. Clearly
report any renewal limitations.

## Phase 4 --- Entitlement Middleware

Implement or improve centralized plan entitlements after understanding
existing route/middleware conventions.

Create `CheckPlan` middleware (or the project-equivalent name if a
consistent existing pattern is present) to guard Growth-only routes.
Also enforce entitlements in controllers/services so direct requests
cannot bypass the UI.

Requirements: - Resolve the authenticated user's tenant from trusted
server-side relationships; never trust a tenant ID submitted by the
browser. - Require an active, verified subscription for paid features. -
Check the feature entitlement and current subscription status. - Return
a clear 403/upgrade response for unauthorized plan access. - Do not
block Starter features for valid Starter users. - Do not grant Growth
access based only on `plan_tier` if subscription status is pending,
failed, past_due, cancelled, or expired. - Display lock indicators and
an Upgrade to Growth action in the UI, but treat these as UX only---the
server gate is mandatory. - Test both direct route access and normal UI
navigation.

## Phase 5 --- Onboarding and Retry Safety

-   Ask the owner to choose Starter or Growth during signup/onboarding.
-   Explain the configured price and plan features.
-   Create the tenant/company and primary branch once, using a
    transaction or safe idempotent operation.
-   Start Paystack checkout only for configured plans.
-   If checkout is abandoned or payment is pending, preserve the
    existing tenant and pending attempt.
-   Let the owner retry payment without creating another tenant/company
    or accidentally duplicating subscription records.
-   Activate entitlements only after verified payment.
-   Show clear pending, success, failed, and retry states.
-   Customers placing printing orders must not be forced to register.

## Phase 6 --- Tenant-Safe Dashboard and Polling

Build the dashboard from real database data, not hardcoded sample
values. Include: - Orders due today, overdue, urgent, awaiting customer
information, awaiting artwork approval, in production, and ready for
collection/delivery. - Quoted value, amount received, and outstanding
balances based on authorized, valid records. - Recent orders with
customer, job type, reference, status, confirmed deadline, payment
status, and next action. - Upcoming deadlines, daily plan, reminders,
and useful empty states. - Functional links to create orders, view
customers, record manual payments, review approvals, and open the
planner.

If the dashboard polls every 10 seconds: - Use an authenticated route
and derive tenant context from the authenticated user. - Apply tenant
scoping and authorization to every query. - Do not accept arbitrary
tenant IDs from polling request parameters. - Apply sensible rate
limiting and return only the minimum data needed. - Test that a user
from Tenant A cannot retrieve Tenant B's data by altering parameters or
IDs.

## Phase 7 --- Order, Upload and Printing-Shop Payment Workflows

Ensure Starter supports: - Public customer order form without customer
signup. - Printing specifications and deadlines. - Private artwork
uploads. - Order tracking and status history. - Price confirmation/basic
quotation. - Manual cash and MoMo payment recording. - Partial payments
and outstanding balances. - Proof approval where applicable. -
Collection tracking.

Validate uploads on the server, use safe server-generated filenames,
store files privately, and authorize every read/download/update. Keep
printing-order payment records separate from Relata subscription
payments. Calculate balances server-side and preserve payment history.

## Phase 8 --- Plans and Pricing

### Starter --- GH₵60/month (provisional)

Potential inclusions: - One branch. - Customer and order management. -
Public order form and QR code. - Private artwork uploads. - Order
tracking and daily planning. - Basic quotations. - Manual cash/MoMo
payment recording. - Artwork approvals where applicable. -
Click-to-WhatsApp. - Basic dashboard and reports.

### Growth --- price must be configured before checkout

Potential inclusions: - Everything in Starter. - Additional branches. -
Advanced branch management. - Staff roles/permissions and job
assignment. - Formal quotations/invoices. - Advanced payment
management. - Online payment integration when implemented. - Controlled
email notifications when implemented. - Advanced reports and exports.

Do not advertise unimplemented features as available. Keep pricing
configurable and do not invent a Growth price.

## Phase 9 --- System-Building Report

Provide a development report, distinct from the shop owner's business
reports, with these statuses: - Implemented and tested. - Implemented
but not tested. - Partially implemented. - Not implemented. - Blocked by
missing configuration/dependencies.

For each item list relevant files/components, actual tests/results,
remaining work, and blockers. Cover onboarding, plan selection, Paystack
checkout, webhook verification/idempotency, subscriptions, entitlements,
tenant isolation, orders, uploads, manual payments, dashboard,
reporting, notifications, and security. Do not expose secrets or
customer data. Never fabricate completion percentages or claim unrun
tests passed.

## Design Requirements

Use the current Relata welcome page as the design reference: -
Background `#0b0c0c`. - Surface `#191a1b`. - Existing green primary
accent and yellow brand accents. - Consistent typography, cards, form
controls, buttons, and responsive layouts. - Laravel Blade, CSS, and
vanilla JavaScript only; no Vue, React, or Inertia.

## Database and Security Safeguards

-   Verify the actual database target before migrations.
-   Never reset, drop, or truncate the database.
-   Preserve existing data and migration history.
-   Never trust client-supplied tenant IDs, plan tiers, prices,
    currencies, or payment status.
-   Keep private files private.
-   Use test Paystack credentials only in development.
-   Test tenant isolation, Growth locks, pending/failed payment
    behavior, signature rejection, duplicate webhook handling,
    amount/currency mismatches, and manual payment balance calculations.
-   Do not expose credentials in reports or logs.

## Execution Order

1.  Audit and map existing user, tenant/company, branch,
    subscription/payment, and migration files.
2.  Propose compatible subscription schema changes; identify existing
    equivalent fields before adding anything.
3.  Verify development database target and explain migrations before
    execution.
4.  Implement Paystack checkout and signature-verified, idempotent
    webhook processing.
5.  Implement `CheckPlan` middleware and server-side entitlement
    enforcement.
6.  Make onboarding retries reuse the same tenant/company and avoid
    duplicate records.
7.  Implement the tenant-safe real dashboard and polling endpoint.
8.  Complete Starter order uploads and manual payment workflows.
9.  Add the system-building report.
10. Run tests and document actual results.

## Final Deliverables

Report what existed, files changed, schema changes, migrations executed
or not executed, Paystack checkout/webhook/verification behavior,
idempotency protections, plan-gating behavior, dashboard/polling
security, test results, environment variable names required (never
values), recurring billing status, and remaining blockers.

Start with the audit. Do not run destructive database commands, do not
use live Paystack credentials, and do not claim anything is secure or
complete without evidence.
