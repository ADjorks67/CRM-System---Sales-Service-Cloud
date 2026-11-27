# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Small business and print shop owners and staff use Relata to manage customers, orders, production, payments, and business insights. Platform administrators manage shops, plans, and subscriptions.

## Product Purpose

Relata is a multi-tenant SaaS for printing shops. It manages the full order lifecycle — customer order requests, artwork and proofs, production status, payments, completed-order history, and business insights — so a shop can run daily operations from one place. The legacy enterprise CRM modules (leads, accounts, contacts, opportunities, cases, tasks, calendar, report/dashboard builders) are removed; Relata only ships the printing-shop workflow.

## Capabilities and Constraints

- Shop workflows include Today, orders, customers, payments, history, insights, branches, quotations, invoices, and billing.
- Growth plan features (quotations, invoices, branches, staff roles) are gated server-side by `plan:*` middleware and `EnsurePlanFeature`; UI may hide them but the backend is authoritative.
- Payment claims stay pending until verified; pending money is never treated as confirmed.
- Available navigation depends on the user's role and subscription entitlements.
- Existing routes, permissions, business logic, and data structures are product constraints for UI refinements.

## Brand Commitments

Preserve the Relata name, existing logo, dark theme, and green accents as requested by the product owner. Keep navigation refinements consistent with the existing visual identity.

## Product Principles

- Every feature must make a printing shop's work easier, clearer, faster, or more reliable.
- Starter is a complete product for a small shop; Growth adds advanced features.
- Keep customer and operational workflows accessible from a shared application.
- Show users the destinations available to their role and subscription.
- Preserve existing workflows when refining the interface.
