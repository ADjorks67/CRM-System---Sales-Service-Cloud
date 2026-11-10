# Phase 7 — Growth (shipped)

Relata Change Request v0.3 Phase 7 Growth is implemented. This note replaces the earlier “deferred” status.

## Product rule

**Relata never mediates shop customer funds.** Shops publish their own MoMo, bank, or external Paystack/payment links. Customers claim payments on tracking; staff confirm or reject in the Relata ledger. Relata Paystack is only for SaaS subscription billing (Starter / Growth GH₵300).

## Shipped requirements

- RL-ROL-001: Growth roles — Branch Manager, Designer, Production, Cashier (+ Starter System Administrator / Shop Assistant)
- Staff `users.branch_id`, order `assigned_to_user_id`, deposit override per order
- RL-RPT-010 / RL-RPT-011: role dashboards, CSV exports, Insights saved presets (`shop_report_presets`)
- Shop-owned payment instructions + per-job-type `deposit_rules`
- RL-QUO-001: quotations and invoices with printable PDF views; tenant-scoped numbering
- RL-PRF-002 / RL-MSG Growth: controlled email opt-in, proof-ready email, proof approval CSV
- Growth SaaS price GH₵300/month; checkout via existing billing / PlanCatalog

## Explicit non-goals (still deferred)

- Relata Paystack subaccounts / splits / holding customer funds
- Activating `PaystackGateway` for print-order charges
- Paid WhatsApp / SMS automation
