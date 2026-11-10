# Relata

## Customer Relationship Management for Printing Shops and Graphic Designers

**Product and Implementation Specification, version 0.2**
**Date:** 1 November 2026
**Status:** Approved direction, ready for repository audit and implementation planning
**Replaces:** the earlier "Pacific Western CRM" draft and the generic CRM Requirements Specification (SRS). Where they conflict with this document, this document wins.
**Design reference:** welcome, login and signup page designs on the project design canvas (https://claude.ai/artifact/RnMQuDpcYFUELBtxrggEmP)

> **Important.** Prices, costs and limits in this document are planning figures to be validated with real shops and re-checked against live provider prices before launch. All money is in Ghana cedis (GH₵). Where a US dollar price was converted, the rate used was **GH₵11.74 per US$1** (Bank of Ghana mid-rate, 11 August 2026, the latest official figure found). Re-check the rate before budgeting.

---

## 1. Product vision

Relata is a customer relationship management (CRM) system for printing shops and graphic designers. It helps a shop receive customer requests, keep every file and specification in one place, confirm deadlines, take payment, and remember each customer, without relying on scattered WhatsApp conversations or memory.

### The problem

Printing shops get requests by WhatsApp, calls, walk-ins and referrals. Many people send files and messages at once, so the person doing the work cannot tell who sent what, or when. Customers say "I sent it two days ago" and nobody can find it. The owner cannot see what is due today, who has paid, or who is coming when.

### The promise

**Every order has a clear customer, specification, file, status, deadline, payment position and next action, and every customer has one complete history.**

### Product principles

1. Customers never create an account to place or track an order.
2. The core product works without paid messaging.
3. The shop owner controls price, deadline, deposit and payment methods. A requested deadline is not a confirmed deadline.
4. Money from customers goes directly to the shop. Relata never holds a shop's money.
5. Starter and Growth share one foundation. Growth is designed now and built after Starter is validated.
6. Language is plain English. A customer who does not know printing terms must still be able to complete the form.
7. Each shop's data is private and separate from every other shop's.
8. Keep it simple enough for one owner with an optional assistant.

---

## 2. Technology constraints

These are fixed and must not drift (an earlier agent session suggested Vue; that is not allowed).

- **Backend:** Laravel (same major version as the existing CRM, confirmed during the repository audit), PHP.
- **Frontend:** Blade templates, HTML, CSS, vanilla JavaScript. No Vue, Inertia, React or other SPA framework.
- **Database:** PostgreSQL, same as the existing CRM.
- **Currency and locale:** GHS, time zone Africa/Accra, phone numbers normalised to +233.
- **File storage:** private object storage (for example Cloudflare R2 or Backblaze B2), not the application server's disk.
- **Theme:** dark with gold accent, defined once as design tokens (see section 16). No hard-coded colours.
- **Tooling:** Cursor with project rules. The previous rule files (`crm-domain`, `crm-core`, `crm-mysql-data` and others) are obsolete and must be replaced by rules for Relata's domain, tenancy and PostgreSQL.
- **No new packages without a stated reason**, maintenance check and the other developer's approval.

---

## 3. Target users

**Initial market:** small and medium printing shops and graphic designers in Ghana. Typical Starter setup: one owner, zero or one assistant, one branch (more with the branch add-on), jobs such as photocopying, document printing, flyers, business cards, invitations, banners, T-shirts and graphic design.

**Growth market:** larger printing businesses with more staff, several branches, formal quotations and invoices, online payments and reporting.

These segments are hypotheses to validate through interviews and a pilot.

### Roles

| Role | Plan | Access |
|---|---|---|
| Owner/Admin | Starter | Everything in their company: settings, branches, subscription, orders, customers, payments |
| Shop Assistant (optional, 1) | Starter | Orders, customers and payment recording per owner-set permissions. No subscription or company settings |
| Branch Manager, Designer/Production, Cashier | Growth | Role-based permissions, job assignment |
| Relata Platform Admin | Internal | Companies, subscriptions, support. No access to customer artwork by default |

---

## 4. Plans, prices and limits

| | Starter | Growth |
|---|---|---|
| Price | **GH₵60 per month** (founding price) | **From GH₵250 per month, to be confirmed** |
| Branches | 1 included, up to 2 extra at **GH₵30 per extra branch per month** | More, with branch managers and company-wide reports |
| Staff | Owner + 1 assistant | Multiple staff and roles |
| Quotes | A final price typed on the order | Formal numbered quotations and invoices |
| Proofs | Simple proof and approval | Full version history, email requests, formal records |
| Payments | Cash, mobile money paid directly to the shop, confirmed by the owner | Online payments through a provider, verified automatically |
| Messaging | Prepared click-to-WhatsApp messages, tracking link | Controlled email; optional paid WhatsApp automation |
| Reports | Basic | Advanced and exportable |

**Pricing policy**

- The first 5 to 10 pilot shops get GH₵60 a month locked for 12 months as a founding price.
- The public Starter price is set after the pilot, expected in the GH₵60 to GH₵100 range, depending on willingness to pay. Nothing is promised publicly beyond the founding price until then.
- A yearly option (pay 10 months, get 12) may be offered.
- No percentage of a shop's sales is charged.
- Do not promise unlimited branches, staff, storage or messaging.

**Starter limits (pilot placeholders, adjust after the pilot):** 5 GB storage per shop, 1 assistant account, about 300 orders per month, 30-day file retention after collection or cancellation.

**Not in Starter:** automated SMS or WhatsApp, WhatsApp greeting/auto-reply set-up tips (decision: removed from Starter), formal invoicing, complex role hierarchies, inventory, machine scheduling, accounting integrations, AI features.

---

## 5. Customer experience (no customer accounts)

### Order journey

1. The customer scans the shop's QR code or opens its order link.
2. They enter their name and phone number.
3. They upload files and choose print options for each file, in plain English.
4. They choose a pickup date and time from the available slots.
5. They see an estimated price and choose how they will pay.
6. The system validates the request and shows an on-screen receipt with the **order reference** and a private **tracking link**.
7. The shop reviews, clarifies if needed, confirms the price and the promised pickup time, and the customer follows progress on the tracking page.
8. The shop records completion, payment and collection.

### Order form (plain English)

Conditional fields: show only what the selected job needs. Example wording for document printing:

| Question | Options (with helper text) |
|---|---|
| How many copies? | Number |
| Colour or black and white? | Colour / Black and white (cheaper) |
| What size of paper? | A4: normal paper, most documents. A3: double that size, for posters and drawings. A5: half of A4, small flyers. Not sure: the shop will advise |
| Print on both sides? | Yes, front and back / No, front only |
| Join the pages? | No / Staple / Spiral binding / Not sure |
| Which pages? | All pages / Only some (for example 1-5, 8) |
| Anything else we should know? | Free text |
| Not sure what you need? | "Tell us what it is for and we will suggest" |

Other job types (business cards, banners, T-shirts, invitations, design work) use the same plain style, for example "Matte (flat, no shine) or glossy (shiny)". Small pictures should accompany paper sizes. The customer also gives: name, phone, optional email, pickup preference (collection or delivery if the shop offers it), and a consent notice (section 17).

### Files

- **Allowed:** PDF; Word (doc, docx); PowerPoint (ppt, pptx); Excel (xls, xlsx); images (jpg, jpeg, png, webp, heic/heif; iPhone photos are converted); design files (cdr, psd, ai, eps, svg).
- **Not allowed at launch:** zip and executable files.
- **Placeholder limits:** 20 MB per file, 10 files and 100 MB per order, plus a "paste a link" box (for example Google Drive) for very large design files.
- Validate by **file content**, not only the extension. Show upload progress; the page must stay light for slow connections and low-end phones.
- Files are stored on private storage under random names with tenant-specific paths and served only through authorised or signed links.
- Files uploaded but not submitted are deleted after 24 hours.
- Design files cannot be previewed in the browser; staff download them.

### Pickup slots

Each branch sets opening hours, closed dates, slot length (default 30 minutes), a minimum lead time (default 2 hours) and a maximum number of orders per slot (default 3). The customer chooses only from available slots. The chosen time is a **requested** pickup time. It becomes **confirmed** only when the shop accepts it.

### Order reference and tracking security

- A unique, non-sequential order reference for display (for example `RL-7K3F`).
- A separate cryptographically random tracking token. The reference alone never exposes order details.
- The tracking page shows only that customer's order: status, confirmed pickup time, price, payment position, and a proof to approve when relevant. It never shows internal notes, other customers, other shops, staff details or financials.
- The shop can revoke or regenerate a tracking link.
- Tokens must not appear in logs or analytics.
- Public forms and tracking pages are rate limited.

### Abuse protection

Anyone with the link can use the form, so the system must resist flooding with fake orders and files:

- limit orders per phone number and per IP per hour
- hidden honeypot field
- a free, invisible bot check (for example Cloudflare Turnstile, verified before adoption)
- temporary file area with automatic cleanup
- storage limit per shop by plan
- content-based file checks
- the shop can block a phone number or pause its order link
- spam orders are easy to dismiss in bulk

---

## 6. Order lifecycle

**New Request, Under Review, Price Sent, Awaiting Customer Confirmation, Confirmed, Design in Progress (if needed), Awaiting Design Approval (if needed), Production, Quality Check (if applicable), Ready for Collection or Delivery, Completed.**

Extra states: Needs Information, On Hold, Cancelled, Unable to Fulfil.

Rules:

- Not every job needs every stage. Photocopying skips design and approval.
- Only authorised shop users confirm the price and the promised pickup time.
- Every order shows its **next action** and who owns it. Overdue, blocked, unassigned and awaiting-customer orders are easy to spot.
- Status changes record who and when. Changes to specifications, quantity, price or deadline after confirmation are recorded in the order history.
- Completion does not imply payment. Collection or delivery is recorded separately.

---

## 7. Owner dashboard ("Today") and CRM features

### Today screen (home)

Answers: **what needs my attention today and what is at risk of being late?**

- New requests to review; orders needing a price or customer reply
- Orders due today, tomorrow, next week; overdue orders; urgent deadlines
- Designs awaiting approval; work in production; ready for collection
- Deposits and balances outstanding; payments awaiting confirmation
- Pickups grouped by time slot; each order card shows code, customer, number of files and pages, a one-line specification summary, a payment chip, status buttons, tap-to-call and a prepared WhatsApp message button
- Search by order code, name or phone (shortcut "/"); filters by date, branch, status, job type, urgency, payment status
- Calendar distinguishing requested and confirmed times
- New orders appear within about 10 seconds (polling), with a toast; polling pauses when the tab is hidden

Urgency is based on deadline and shop-defined priority. A customer choosing an urgent date does not create a promise.

### Customer relationship features (the core of the CRM)

- **Customer profile:** all orders, files, total spent, unpaid balance, last visit, notes, tags (for example regular, business)
- Customers recognised on the shop side by normalised phone number; duplicates can be merged
- **Order again:** copies a previous order's specifications into a new order
- **Follow-up reminders:** quote not answered, balance unpaid, ready but not collected, repeat order due
- Customer search by name or phone
- Complaints and order issues (reprints) logged against the customer and order

### Quick manual entry

Walk-in and WhatsApp orders are entered in three fields (name, phone, what they want) and completed later. If this is slow, shops will not use the product.

---

## 8. Payments and pricing

### Price list and estimates

The owner sets a price list in settings (for example per page by colour, paper size and sides, plus binding fees and a minimum charge). The customer sees an **estimate** labelled "the shop will confirm the final price". The owner can override before confirming. Never hard-code prices or fee rates.

### Starter payments

- Methods per shop: cash at pickup; mobile money paid directly to the owner's number; bank details as a text option.
- For mobile money the order and thank-you pages show the owner's network, number, account name and exact amount, plus the order code to use as the reference, with a "copy number" button.
- The customer taps "I have paid" and may enter the transaction ID. The order shows **Awaiting confirmation**. The owner confirms ("Confirm payment") or rejects ("Not received"). The record shows who confirmed and when, and that it is a staff-confirmed payment, not provider-verified.
- Optional owner-defined deposit (for example 20%). Production does not start until required deposit and approvals are satisfied under the shop's policy.
- Show quoted amount, deposit required, amount paid and balance due. Partial payments allowed. Overpayment needs the owner's confirmation.
- Define a `PaymentGateway` interface now with only a manual implementation.

### Growth payments

- Online mobile money and card checkout through a reputable provider, with the shop paid **directly** (the provider's subaccount and split features are the leading option; Paystack is a candidate to evaluate for Ghana). Settlement is not instant; check the provider's schedule (reported as the next working day).
- Status only from **verified provider webhooks**, never from the browser redirect, with signature checks and idempotent processing. Never store card numbers.
- States: initiated, pending, successful, failed, cancelled, refunded. Keep a payment ledger and reconciliation.
- Fees: decide transparently who pays them. One source reported 1.95% for local payments in Ghana; verify. Never hard-code rates.
- Confirm with the provider and a lawyer whether this arrangement keeps Relata outside payment-licensing obligations.
- Provider secret keys live only in environment configuration.

---

## 9. Messaging

**Starter:** no paid messaging.

1. On-screen confirmation after order submission, with the tracking link.
2. The shop dashboard shows new requests and items needing attention.
3. A button opens WhatsApp with a prepared message and the tracking link. A person chooses whether to send it. The system never claims a message was sent unless an integration confirms it.

**Growth:** controlled email for important events only (quotation or invoice issued, proof ready, information needed, ready for collection, payment receipt), with templates. Link to a secure page; do not email private artwork. Optional paid WhatsApp automation and SMS only after demand and unit economics are confirmed: opt-in, per-plan limits or usage charges, delivery tracking, duplicate prevention and fallback.

**Decision:** the WhatsApp Business greeting-message set-up tip is **not** part of Starter.

---

## 10. Artwork proofs and approval

**Starter (simple):** staff uploads a proof for an order. The customer opens it on their tracking page and chooses Approve or Request changes, with a comment. The decision, comment and time are recorded, and a new proof does not erase earlier ones.

**Growth (full):** complete version history, approval requests by email, formal approval records, and authorised staff marking approval on a customer's behalf with an audit trail.

Customer approval authorises that version for production. Jobs that do not need proofs skip this step.

---

## 11. Companies and branches

- One printing business is one **company** (tenant). The owner manages subscription and settings.
- A company has one or more **branches**. Starter allows 1 included plus up to 2 extra (GH₵30 each per month).
- **Branch screens (Starter):** add and edit branches, branch switcher in the header, per-branch order link and QR poster, per-branch hours and slots, branch filter on the dashboard, and transfer of an order between branches (recorded in history).
- The owner sees all branches. Staff see their assigned branch.
- Every order belongs to the correct company and branch. Extra-branch billing starts manual.
- Branch managers and per-branch staff roles belong to Growth.

---

## 12. Tenancy and architecture

**Decision:** one PostgreSQL database shared by all shops, with `tenant_id` (company) on every tenant-owned table, enforced automatically.

- A global query scope applies the tenant filter to every tenant-owned model; writes set `tenant_id` automatically.
- Use PostgreSQL **row-level security** as a second lock where practical.
- Tenant-specific storage paths and signed access to files.
- Automated tests actively try to cross the wall (read, update, delete, file download, tracking links) and must fail safely.
- Reserved and unique shop slugs.
- Separate databases per shop are considered only for much larger customers later.
- Centralised plan entitlement checks (no plan rules scattered through controllers or views).

### Suggested entities

Company/Tenant, Branch, User and Role, Customer, Order, Order file, Order status history, Price list item, Payment, Proof and Approval, Notification log, Subscription and Entitlement, Audit log, Shop settings (hours, slots, payment details, templates). Do not simply rename the old CRM tables; create purpose-built models. Back up and plan rollback before any migration of existing data.

---

## 13. Shop onboarding (setup wizard)

A short guided sequence after signup so a new shop is live in about 10 minutes:

1. Shop name and order link
2. Opening hours and pickup slots
3. Price list (with sensible defaults to edit)
4. How you get paid (mobile money number and account name, deposit rules)
5. Your printable QR poster

Starter uses four or five screens, can be resumed, and shows a checklist on Today until finished.

---

## 14. Subscriptions and platform administration

A separate platform administration area lets Relata staff view companies and subscription states, change entitlements, see payment status, suspend or reactivate under published terms, support account recovery, and view operational metrics without exposing customer artwork.

Subscriptions support trial or paid state (policy to be decided), plan, billing interval, renewal date, and states active, past due, cancelled and suspended, plus branch limits, entitlements and history. Billing can be manual at first (mobile money), but the database must support later provider integration. Collect the first few payments by hand and set the status manually.

---

## 15. Existing CRM mapping

Audit the repository before changing code. The mapping is conceptual and does not assert what is already implemented.

| Existing CRM | Relata |
|---|---|
| Leads | Order requests; not a sales-lead workflow |
| Accounts | Tenant company; business customers modelled separately |
| Contacts | Customers |
| Opportunities | Orders (and Growth quotations) |
| Cases | Reprints and order issues |
| Tasks, Calendar | Deadlines, follow-ups, collection schedule |
| Reports, Dashboard | Today and order, payment and branch reports |
| Roles | Owner and assistant, expanded in Growth |
| Activity history | Order history and audit trail |

---

## 16. Public pages and design

Reference designs are on the design canvas. Dark (default): background `#0B0C0C`, surface `#191A1B`, cream text `#FFFDF7`, muted `#9E9E9E`, gold `#E6C85C`, borders `#2C2E30`. Light: chalk `#FDFDFB`, stone cards `#F4F3EE`, midnight text `#1C1D1F`, muted `#60646C`, matte gold `#D1B03B`, borders `#E2E0D5`. Exact values live in `resources/css/tokens.css`.

- **Welcome page:** header navigation (Features, How it works, Pricing, About, Log in, Create your shop); hero with a drawn illustration; eight feature cards; four "get started" steps; pricing (Starter GH₵60 founding price, extra branch GH₵30, Growth "from GH₵250, to be confirmed"); About; closing call to action; footer links to Privacy Notice, Terms and Contact. Real printing-shop photos can replace the drawn illustration later, compressed (WebP) and lazy-loaded for slow phones.
- **Login:** email or phone, password, keep me logged in, forgot password, link to create a shop. Throttled, generic error messages.
- **Signup (create your shop):** name, shop name, phone, email, password, consent to Terms and Privacy Notice, preview of the order link. Creates the company and owner account and starts the setup wizard. Replaces the earlier "first administrator only" idea.
- Light motion only; respect reduced-motion. Responsive from 320 px. Contrast at least 4.5:1. The web address shown is a placeholder until the domain is bought.
- Buttons use one component set (primary gold, secondary outline, ghost, danger) with hover, focus, disabled and loading states.

---

## 17. Security, privacy and reliability

**Security**

- Tenant isolation on every read and write; server-side authorisation (never only hidden buttons).
- Secure authentication, password reset, login throttling, session timeout.
- Private file storage with signed, temporary access; file type, size and content validation; malware scanning decision to be made.
- CSRF protection and standard Laravel practices; secrets only in environment configuration.
- Audit trail for approvals, payments, ownership and branch transfers.
- Backups with tested restoration; error logging and monitoring.
- Never store card credentials.

**Privacy (Ghana Data Protection Act, 2012, Act 843)**

- Shops hold their customers' personal data, and Relata processes it for them. Act 843 requires data controllers and processors to register with the Data Protection Commission, and processing without registering is an offence. The Commission announced spot checks and enforcement from 5 October 2026. Confirm with the Commission which registration (controller, processor or both) applies to Relata and to each shop, and the fees and renewal period.
- Provide a Privacy Notice and Terms of Service, written with a lawyer, explaining what is collected, why, who sees it and how long it is kept.
- Store consent text and time on each order. A consent checkbox on the order form and on signup.
- Retention: artwork deleted 30 days after collection or cancellation by default (order records kept); a customer or shop can request export or deletion.
- Do not put tracking tokens in logs or analytics.
- Define a breach-response procedure.
- This document is not legal advice.

---

## 18. Costs (planning, in cedis)

Rate used: GH₵11.74 per US$1 (see note at the top).

| Cost | Covers | Rough cost |
|---|---|---|
| Server | Runs the app and database | GH₵47 to 117 per month (about US$4 to 10; entry plans listed at about $4 to $6.49) |
| Domain (.com) | Web address | GH₵123 to 219 per year (about GH₵10 to 18 per month; $10.46 to $18.68 by registrar; wholesale rises 1 Nov 2026) |
| File storage | Artwork, proofs | About GH₵0.18 per GB per month on Cloudflare R2 (first 10 GB free) or about GH₵0.08 on Backblaze B2; a shop keeping about 5 GB costs about GH₵1 or less |
| Backups, email, monitoring | Recovery, order emails, error alerts | Not yet priced; verify |
| Online payment fees (Growth) | Provider charge | To verify; decide who pays |
| Not included | Your time and support, tax and registration, mobile money charges on shops' subscription payments, Data Protection Commission fees | |

Fixed costs are roughly GH₵60 to 150 per month before the unpriced items, so one to three paying Starter shops cover them; the real costs are support time, tax and fees. Calculate gross margin per shop including storage, support and fees. Use one server and one domain for all shops (shops use links such as `domain/order/shop-name`). Keep the domain stable: printed QR codes contain it, and changing it breaks them.

---

## 19. Requirements and acceptance criteria

Plan column: **P** = needed for the pilot slice, **S** = Starter, **G** = Growth (design for it now).

| ID | Requirement | Plan | Acceptance criterion |
|---|---|---|---|
| RL-TEN-001 | Every tenant-owned record carries `tenant_id`, applied automatically | P | A test proves a user of company A cannot read, edit or delete company B's records, files or tracking links |
| RL-TEN-002 | PostgreSQL row-level security as a second safeguard | S | Queries without the tenant context return no rows |
| RL-AUTH-001 | Shop signup creates company and owner | P | A new visitor can create a shop and land in the setup wizard |
| RL-AUTH-002 | Login, logout, reset, throttling | P | Wrong passwords are throttled; reset links expire |
| RL-AUTH-003 | Optional assistant with owner-set permissions | S | Assistant cannot reach subscription or company settings |
| RL-WIZ-001 | Setup wizard (name and link, hours, prices, payment, QR poster) | S | A new owner can publish a working order link in about 10 minutes |
| RL-ORD-001 | Public order form needs no account | P | Customer submits an order with files without registering |
| RL-ORD-002 | Plain-English, job-type-aware fields with helper text | P | Only relevant questions appear; every technical term has a plain explanation |
| RL-ORD-003 | Non-sequential order reference plus separate random tracking token | P | Order reference alone never reveals order details |
| RL-ORD-004 | Manual order entry in three fields | P | Staff can create a walk-in or WhatsApp order in under 30 seconds |
| RL-ORD-005 | Lifecycle with optional stages, history and next action | P | Status changes record who and when; skipped stages are allowed |
| RL-ORD-006 | Requested versus confirmed pickup time | P | Only authorised users confirm; customer sees both |
| RL-FIL-001 | Allowed file types and limits (section 5) | P | Disallowed or oversized files are rejected; HEIC converted |
| RL-FIL-002 | Private storage, signed access, content validation | P | File URLs are not guessable or public; mismatched content rejected |
| RL-FIL-003 | Retention and temporary-file cleanup | S | Unsubmitted files deleted after 24 hours; collected-order files after the retention period |
| RL-SLOT-001 | Hours, closed dates, slot length, lead time, max per slot per branch | S | Customers can only choose available slots; full slots are hidden |
| RL-ABU-001 | Rate limits, honeypot, bot check, storage quota, block number, pause link | P | Automated tests show floods are rejected; owner can block and pause |
| RL-TRK-001 | Private tracking page | P | Shows only that order; revoke or regenerate works |
| RL-PRC-001 | Price list and customer estimate with owner override | S | Estimate is labelled provisional; final price is owner-set |
| RL-PAY-001 | Cash and direct mobile money with "I have paid" and owner confirmation | P | Order moves through awaiting confirmation, confirmed or rejected, with audit |
| RL-PAY-002 | Deposit policy, balance, partial payments | S | Balance equals total minus confirmed payments; production gate enforced |
| RL-PAY-003 | `PaymentGateway` interface, manual implementation only | S | No provider code in Starter |
| RL-PAY-004 | Online payments with verified, idempotent webhooks, direct settlement | G | Replayed webhooks do not double-apply; status never set from redirect |
| RL-CUS-001 | Customer profile, history, balance, notes, tags | S | One page shows a customer's full history |
| RL-CUS-002 | Order again | S | Copies previous specifications into a new draft order |
| RL-CUS-003 | Follow-up reminders and duplicate merge | S | Reminders appear on Today; merge keeps history |
| RL-DSH-001 | Today screen with counts, pickups by slot, payment chips, filters, search | P | Matches section 7 |
| RL-DSH-002 | Near-live new-order updates | P | New orders appear within about 10 seconds; polling pauses in hidden tabs |
| RL-MSG-001 | Prepared click-to-WhatsApp messages with merge fields | S | Button opens WhatsApp with the message; system never claims it was sent |
| RL-PRF-001 | Simple proof and approval (Starter) | S | Approve or request changes recorded with version and time |
| RL-PRF-002 | Full proof history and email requests | G | Earlier versions retained; approval records exportable |
| RL-BRN-001 | Branch screens: create, edit, switcher, per-branch link, QR, hours, filter | S | Owner manages up to 3 branches; staff see their branch only |
| RL-BRN-002 | Order transfer between branches with history | S | Transfer is logged |
| RL-SUB-001 | Subscription and entitlement model, central limit checks, manual billing | P | Branch and storage limits enforced server-side |
| RL-SUB-002 | Automated billing | G | Provider integration with tested failure handling |
| RL-PLT-001 | Platform admin area | S | Platform admin can view and suspend companies without seeing artwork |
| RL-QUO-001 | Formal quotations and invoices | G | Numbered documents with PDF export |
| RL-ROL-001 | Expanded roles and job assignment | G | Role permissions tested |
| RL-WEB-001 | Welcome, login and signup pages (section 16) | P | Match the design canvas; responsive; contrast at least 4.5:1 |
| RL-DS-001 | Design tokens and button/icon components | P | No hard-coded colours outside the tokens file |
| RL-PRV-001 | Consent capture, Privacy Notice, Terms, retention, export and deletion | S | Consent text stored per order; deletion and export procedures tested |
| RL-PRV-002 | Data Protection Commission registration confirmed before public launch | S | Registration status recorded before paid launch |
| RL-OPS-001 | Backups with tested restoration, logging, monitoring | S | A restore drill succeeds |

---

## 20. Implementation phases

The development agent produces the detailed task plan for each phase before any code is written. A phase is not finished until its acceptance criteria and tests pass.

- **Phase 0: Repository audit and discovery.** Inspect the existing Laravel code, migrations, authentication, tests and deployment. Identify reusable parts, blockers and migration risks. Interview 5 to 10 printing shops and designers about volumes, deadlines, payment habits and willingness to pay. No large rewrite before the audit.
- **Phase 1: Pilot slice.** Tenancy, signup and login, shop settings, the public order form with files and plain-English options, order reference and tracking page, orders list and statuses, Today screen, manual order entry, payment recording and confirmation, subscription structure (manual billing), abuse protection, welcome, login and signup pages, design tokens. Deploy for one or two friendly shops.
- **Phase 2: Complete Starter.** Setup wizard, pickup slots and calendar, price list and estimates, deposit policy, customer profiles and order again, follow-up reminders, simple proofs, branch screens, click-to-WhatsApp messages, platform admin, retention jobs, privacy features.
- **Phase 3: Pilot and hardening.** 5 to 10 real shops. Test low-end phones and slow connections, upload reliability, tenant isolation, backups and restoration. Collect feedback and willingness to pay.
- **Phase 4: Paid Starter launch.** Set the public price, publish terms, privacy and support channel, confirm Data Protection Commission registration, enable billing or a controlled manual process, monitor cost and failures.
- **Phase 5: Growth.** Roles, formal quotations and invoices, online payments with verified webhooks, controlled email, advanced reports, optional paid messaging.

---

## 21. Testing

Automated tests at minimum cover: tenant isolation (including files and tracking links); authentication and authorisation; branch access; public order submission without login; validation and file handling (types, sizes, content, HEIC); unique references and secure tracking tokens; status transitions and history; requested versus confirmed pickup times; slot availability; price estimate calculation; deposit and balance calculations; manual payment claims and confirmation; subscription entitlements and branch limits; proof approval and version history; abuse protection (rate limits, honeypot, quotas); retention clean-up; and, before Growth, webhook signature checks and idempotency.

Also test failure cases: duplicate submissions, expired or revoked tracking links, a user attempting another tenant's data, and a backup restore drill. Check layouts at 320 px and contrast in the browser.

---

## 22. Success metrics (proposed targets; confirm before the pilot)

Set numbers before the pilot so results are not judged after the fact.

| Metric | Proposed target |
|---|---|
| Shops interviewed in Phase 0 | 10 |
| Pilot shops live | 5 to 10 |
| Share of a pilot shop's orders handled in Relata after 4 weeks | at least 70% |
| Order submissions that succeed (files included) | at least 95% |
| Time for staff to enter a manual order | under 30 seconds |
| Customers who check the tracking page instead of messaging for status | at least 50% |
| Pilot shops willing to pay after the pilot | at least 60% |
| Critical security issues at launch | 0 |
| Support requests per shop per week | tracked; target set after the first month |
| Hosting, storage and fee cost per shop | tracked monthly; gross margin per plan calculated |

Also measure overdue jobs, jobs delayed awaiting approval, weekly active shops, subscription conversion and retention, and shops willing to recommend Relata.

---

## 23. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Shops and customers prefer WhatsApp | The order link is optional for customers; staff enter WhatsApp and walk-in orders in three fields; prepared WhatsApp messages |
| GH₵60 is too high or too low | Founding price for the pilot, test with the four-price-question method, set the public price after |
| Customers abandon a long form | Plain English, conditional fields, files first, progress shown, light page |
| Slow connections and mobile data costs | Light pages, upload progress, compressed images, HEIC conversion |
| Spam and junk uploads | Abuse protections (section 5), quotas, cleanup |
| Storage growth | Limits, object storage, 30-day retention, monitoring |
| Tenant data leaks | Global scope, row-level security, tests that attack isolation |
| Payment disputes | Owner-confirmed records now; verified webhooks and ledger in Growth |
| Data protection non-compliance | Register with the Commission, privacy notice, consent, retention, lawyer review |
| Domain changes break printed QR codes | Choose the domain carefully before printing |
| Competitors (print shop software exists internationally) | Focus on Ghana: mobile money, WhatsApp habits, plain English, low price, simplicity |
| Growth features delay launch | Design for Growth, build Starter first |

---

## 24. Open decisions

1. Final public Starter price after the pilot (expected GH₵60 to 100)
2. Growth price (placeholder "from GH₵250") and what it includes first
3. Domain name and availability (relata.com is unconfirmed)
4. Trial policy (none, 14 or 30 days)
5. Online payment provider, fees, settlement and licensing position
6. Which shops, if any, accept delivery
7. Malware scanning approach for uploads
8. Final file retention period and size limits after pilot data
9. Exact Data Protection Commission registration category and fees
10. Whether photos for the welcome page will be the team's own or free-licence stock

---

## 25. Final product decision

Build **Relata** as a multi-tenant customer relationship management platform for printing shops and graphic designers with:

- customer ordering by QR code or link without signup, in plain English, with files and pickup slots
- a practical owner-first workflow and Today screen
- customer profiles, order history and follow-ups as the CRM core
- direct-to-shop payments, owner-confirmed in Starter and provider-verified in Growth
- branch screens and an optional assistant in Starter
- strong tenant isolation, privacy and security
- no required paid messaging in the first release

Build the architecture for both plans, implement Starter first, pilot with real shops, and expand only when evidence supports the investment.

**Next engineering action:** inspect the existing repository, replace the obsolete Cursor rules, and let the agent produce a file-by-file change plan for Phase 1 before modifying code.
