# Relata Change Request v0.3

**Amends:** Relata Product and Implementation Specification v0.2 (1 November 2026)
**Source:** product review of the working build (order page, customers, users, user menu, Today screen) and the owner's spoken feedback
**Status:** Ready for agent planning. Where this document conflicts with v0.2, this document wins.

> **How to use this document.** The development agent must first inspect the repository and produce a file-by-file plan for each section below, then wait for approval before changing code. Each requirement has an ID and acceptance criterion so it can be cited in commits and tests.

---

## 1. Assumptions to confirm (flagged, not final)

| # | Assumption | If wrong |
|---|---|---|
| A1 | "30" for extra branches means **GH₵30 per branch per month** | Change the price in settings and the welcome page |
| A2 | The "read-only user" means **customers viewing their own order**, not a staff role | Add a staff Read-only role back to the Users page |
| A3 | "Privacy" in the user menu is the old CRM's data tools (the address is `/gdpr`) | Keep as is if it was built for Relata |
| A4 | The owner wants an admin-only **Insights** page in Starter and role-based dashboards in Growth | Adjust section 7 |
| A5 | "Finish setup" stays as a checklist on Today **and** a guided first-run wizard | Drop one of them |

---

## 2. Order page redesign

**Problem:** details, status, deadline, price, payments, files, proofs and history sit on one long page with five separate save buttons. The owner cannot tell what to do next, and the page does not show customer-sent files.

### Requirements

| ID | Requirement | Acceptance criterion |
|---|---|---|
| RL-ORD-010 | **Summary bar** at the top: order code, customer name and phone, status badge, payment badge, confirmed deadline, WhatsApp button | Visible on every tab; badges use consistent colours |
| RL-ORD-011 | **Tabs:** Details, Files, Payments, Proofs, History. Current tab is kept in the URL (for example `#payments`) | Tab choice survives refresh; keyboard accessible |
| RL-ORD-012 | **Next step panel** groups status update, confirm pickup time and confirm price in one place, with one clear primary action based on the order's state | A new request shows "Review and confirm"; a confirmed paid order shows "Start production" |
| RL-ORD-013 | **Details tab** contains only the order specification and customer contact fields, with a single Save | Saving shows a toast, not an inline message in the page |
| RL-ORD-014 | **Payments tab** lists customer name, date, amount, method, reference and status, with Record payment, Confirm and Reject | Confirm and Reject are audited; totals, deposit and balance shown |
| RL-ORD-015 | **History tab** shows events in plain words with readable dates, for example "Mon 2 Nov, 10:24 am: pickup time confirmed" | No raw timestamps or internal state names |
| RL-ORD-016 | **Files tab** shows customer-uploaded files first, with name, size and a download button; the shop's own artwork upload is a separate, clearly labelled section | If the customer uploaded files they are visible; if not, the empty message says "The customer did not upload any files" |
| RL-ORD-017 | **Proofs tab** explains the feature: "A proof is a preview of the finished design that you send the customer to approve before printing." Hidden for jobs that do not need design | Explanation shown whenever the tab is empty |
| RL-ORD-018 | **Plain-English values:** no raw values such as `full_colour` or `single`. Labels read "Full colour", "One side", "Both sides" | No snake_case or enum strings in any view |
| RL-ORD-019 | **Friendly inputs:** paper size, material and finishing are selects with a "Not sure" option and an "Other" text box; money shows as GH₵5.00; dates as "Mon 2 Nov, 10:24 am" | Verified on Details, Today, Payments and the tracking page |

**Investigate first:** why the Files section says "No artwork uploaded yet" when an order came through the public form. The agent must check whether customer files are stored but not displayed, never stored, or filed in a different table, and report before fixing.

---

## 3. Customer tracking ("Track your order")

Customers never have accounts. The old "read-only user" idea is replaced by this page.

| ID | Requirement | Acceptance criterion |
|---|---|---|
| RL-TRK-010 | Customers open their **private link**, or enter **order number plus the last 4 digits of their phone** on the shop's "Track your order" page | Wrong combinations show a generic error; attempts are rate limited |
| RL-TRK-011 | The page shows: status with a step-by-step progress line, confirmed pickup time, price quoted by the shop, payment status and balance, and any proof awaiting approval | Never shows internal notes, staff names, other customers or other shops |
| RL-TRK-012 | Customers can approve a proof or request changes and tell the shop they have paid | Actions are recorded with time and the order history |
| RL-TRK-013 | The page uses the same dark and gold look as the welcome page and works at 320 px | Passes visual and contrast checks |
| RL-TRK-014 | The shop can revoke or regenerate a link | Old links stop working immediately |

---

## 4. Users and roles

| ID | Requirement | Acceptance criterion |
|---|---|---|
| RL-ROL-010 | **Remove** the old Sales Manager, Sales Representative, Service Representative and Read-only User roles from the Users page, seeds and role pickers | No migrated or seeded user holds a removed role |
| RL-ROL-011 | **Remove demo accounts** (`admin@crm.test`, `readonly@crm.test`, `sales.manager@crm.test` and similar) from non-development environments, including the duplicate System Administrator | A production seed creates no demo users |
| RL-ROL-012 | **Starter roles:** System Administrator (the owner) and **Shop Assistant**, with up to **2** assistants (v0.2 said 1) | Adding a third assistant is blocked with a clear upgrade message |
| RL-ROL-013 | Shop Assistants can use Today, Orders, Customers and record payments, but **not** Insights, Users, Branches billing or Settings | Server-side authorisation tests, not just hidden menus |
| RL-ROL-014 | Growth roles (Branch Manager, Designer, Production, Cashier) are not shown until built | No Growth role appears in Starter |

---

## 5. User menu

| ID | Requirement | Acceptance criterion |
|---|---|---|
| RL-MNU-010 | Remove **API tokens** | No menu entry or route in Starter |
| RL-MNU-011 | Keep **MFA** | Owner can enable and disable it |
| RL-MNU-012 | Rename **Privacy** to "Privacy and my data" with a one-line explanation, or hide it until rebuilt for Relata | Description is visible; no old CRM wording |
| RL-MNU-013 | Menu order: Users, Privacy and my data, MFA, Sign out | Matches the list |

---

## 6. Today screen, setup and branches

| ID | Requirement | Acceptance criterion |
|---|---|---|
| RL-DSH-010 | Each Today card (Due today, Overdue, Upcoming 7 days, Awaiting customer, Ready for collection, Outstanding balances) shows a **count** and **opens a full filtered list** | Clicking a card lists exactly the orders counted |
| RL-DSH-011 | Cards use larger counts, icons, status chips and helpful empty states (for example "No orders due today. Share your order link to get more.") | Every empty card suggests a next step |
| RL-DSH-012 | Consistent spacing between cards, and the same card style as the rest of the app | Verified at 320, 768 and 1280 px |
| RL-WIZ-010 | **Finish setup** checklist stays on Today until complete; a **guided first-run wizard** walks through shop name and link, opening hours, prices, payment details and the QR poster | Checklist items link to the right settings; completing all hides the panel |
| RL-BRN-010 | The **Branches** menu stays visible. It shows existing branches and a card "Need another location? Add a branch for GH₵30 a month" with an Add branch button | Visible to owners; hidden from assistants |
| RL-BRN-011 | Adding a branch creates it as **pending** until the owner's payment is confirmed (manual billing), then it goes live with its own link, QR poster, hours and slots | Pending branches cannot take orders |
| RL-BRN-012 | Starter allows **2 extra branches** (3 total) | A fourth branch is blocked with an upgrade message |

---

## 7. Insights and reports

### Starter: one basic Insights page, owner only (RL-RPT-001..003)

- **Period:** Today, This week, This month, custom range.
- **Numbers:** orders received and completed, money collected (confirmed payments only), total quoted value, outstanding balances, average order value, orders finished on time against the confirmed deadline.
- **Breakdowns:** by job type, by payment method, busiest days and pickup times, top and repeat customers.
- **Branch comparison:** shown only when the shop has more than one branch.
- **Weekly summary:** a printable page that can be saved as PDF.
- **Charts:** simple bars and numbers in plain SVG or CSS; no new chart library.
- **Accuracy:** each number matches the filtered Orders list on click-through; Africa/Accra time; tenant isolation applies.

### Growth: role-based dashboards (RL-RPT-010..011)

| Role | Dashboard shows |
|---|---|
| Owner | All branches, revenue trends, staff workload, comparisons |
| Branch manager | Own branch: orders, deadlines, collections |
| Designer | My jobs, proofs awaiting approval, deadlines |
| Production | Queue by deadline, ready for collection |
| Cashier | Payments to confirm, balances, today's pickups |

Plus exports (CSV, Excel), saved reports and custom ranges.

---

## 8. Visual polish ("it looks raw")

| ID | Requirement | Acceptance criterion |
|---|---|---|
| RL-UI-010 | **Header:** fix the blank square buttons (icons not loading) with real icons, labels and tooltips; keep one gold "+ New order" button and drop the duplicate "Orders" button | Every icon button has an accessible name |
| RL-UI-011 | **One theme:** make the whole app dark with proper card surfaces, matching the welcome page; use gold for buttons and highlights, not for body text on light backgrounds | Contrast at least 4.5:1 for text; no gold-on-cream text |
| RL-UI-012 | **Tables:** Users and Customers get bigger rows, hover state, initials avatars, role and status badges, and real buttons for actions. Customers also show last order, total spent and balance | Matches the design tokens |
| RL-UI-013 | **Toasts** for saved, error and confirmation messages instead of inline "Order details updated." text | Messages disappear and are announced to screen readers |
| RL-UI-014 | **Branding clean-up:** remove "Sales & Service Cloud" and "PRINTING CRM"; add a favicon and proper page titles ("Orders · Relata") | No old CRM wording remains (grep check) |
| RL-UI-015 | **Mobile:** Today, Orders and the order page work at phone width | Checked at 320 px |
| RL-UI-016 | Use the existing design tokens and button components; no hard-coded colours | Grep check outside the tokens file |

---

## 9. Spec updates (v0.2 to v0.3)

- Assistants in Starter: **up to 2** (was 1). Update the plan table and limits.
- Starter roles: System Administrator and Shop Assistant only. Customers use tracking links.
- Starter includes an admin-only **Insights** page; Growth includes role-based dashboards.
- Add requirement groups RL-ORD-010..019, RL-TRK-010..014, RL-ROL-010..014, RL-MNU-010..013, RL-DSH-010..012, RL-WIZ-010, RL-BRN-010..012, RL-RPT-001..003 and 010..011, RL-UI-010..016.
- Update the welcome page pricing card to say "1 branch and up to 2 assistants" and "extra branches GH₵30 per month, up to 2".

---

## 10. Agent instructions

1. **Audit first.** Read the repository. Report how orders, files, payments, proofs and history are stored, why customer files may not display, and which old CRM roles, seeds, menu items and strings remain. Do not edit code during the audit.
2. **Plan.** Produce a file-by-file plan for each section in this document, in this order: roles and clean-up (4, 5, 8 branding), order page (2), Today and setup (6), tracking page (3), Insights (7), visual polish (8). Mark risks and migrations. Wait for approval.
3. **Build in small commits** with requirement IDs, for example `feat(orders): tabbed order page [RL-ORD-011]`.
4. **Constraints (unchanged):** Laravel, Blade, vanilla JavaScript, PostgreSQL; no SPA framework; no hard-coded colours; every query tenant-scoped; server-side authorisation for every action.
5. **Tests:** feature tests for tab content, tracking page access and rate limiting, role restrictions, branch limits, Insights totals against the Orders list, and tenant isolation. Run the formatter and the full test suite before each pull request.
6. **Report back** with what changed, what was skipped and any question the document did not answer. Do not guess on ambiguous items; list them.

---

## 11. Still open

- Confirm assumptions A1 to A5.
- Mock-ups of the new Order page and Today screen before the build (optional).
- Whether the first-run wizard and the checklist should both ship in the pilot slice or the wizard in Phase 2.
- Growth price and role details remain to be decided after the pilot.
