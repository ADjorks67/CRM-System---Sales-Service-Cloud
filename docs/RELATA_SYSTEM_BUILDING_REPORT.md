# Relata System-Building Report

Statuses below reflect automated tests actually run for this master-audit implementation. Secrets and customer data are omitted.

## Legend

- **Implemented and tested** — code shipped and covered by passing automated tests in this change set.
- **Implemented but not tested** — code present; dedicated automated coverage thin or not re-run here.
- **Partially implemented** — usable slice with known gaps.
- **Not implemented** — intentionally deferred.
- **Blocked** — needs configuration or external dependency.

---

## Phase 0 — Plan config alignment

| Status | Implemented and tested |
| --- | --- |
| Files | `config/relata.php`, `RoleSlug`, `.env.example`, `PlanCatalogGrowthConfigTest` |
| Behavior | Growth includes **10** branches; per-branch allowances/extra prices for designer/production; Shop Owner label corrected; Growth checkout still disabled when price empty |
| Tests | `PlanCatalogGrowthConfigTest` |

## Email verification

| Status | Implemented and tested |
| --- | --- |
| Files | `EmailVerificationCodeService`, verification controllers/views, `routes/auth.php` |
| Behavior | **6-digit code** (not signed link); rate-limited resend; verification never activates subscription |
| Tests | `EmailVerificationTest` |
| Mail | Primary transport: **Brevo SMTP** via `MAIL_*` (Resend optional) |

## Staff invitations & assignments

| Status | Implemented and tested |
| --- | --- |
| Files | `staff_invitations`, `staff_branch_assignments`, `StaffInvitationService`, Team UI |
| Behavior | Invite/accept/revoke; accept creates branch assignment; chargeable designer/production seats stay inactive until Paystack add-on paid; deactivate preserves history |
| Tests | `StaffInvitationTest`, `StaffBranchAssignmentTest` |

## Extra-branch Paystack billing

| Status | Implemented and tested |
| --- | --- |
| Files | `subscription_add_on_charges`, `AddOnCheckoutService`, `AddOnActivationService`, `BranchController`, webhook processor |
| Behavior | Pending branch → owner confirmation → Paystack → verified activation; no silent `confirmPayment`; Growth branches within included limit go live without add-on charge |
| Tests | `BranchPendingAndLimitsTest` |

## Per-branch staff billing

| Status | Implemented and tested |
| --- | --- |
| Files | `GrowthStaffBillingCalculator`, Team billing breakdown UI |
| Behavior | Accra 6 / Kumasi 5 / Takoradi 7 designers → GH₵60 extras; no cross-branch pooling; manager/cashier/assistant extras remain unpriced until configured |
| Tests | `GrowthStaffBillingCalculatorTest` |

## Paystack SaaS subscription

| Status | Implemented and tested |
| --- | --- |
| Files | Existing billing services + checkouts |
| Tests | `PaystackSubscriptionBillingTest` |

## Proof gate & artwork filenames

| Status | Implemented and tested |
| --- | --- |
| Files | `DepositGateService`, shop setting `require_proof_approval_before_production`, `OrderFileDownloadName` |
| Behavior | Production blocked when proofs required/unapproved; download names like `Ama_Mensah_ORDER-1042_Business-Card_Artwork.pdf` |
| Tests | `ProofBeforeProductionTest`, `OrderFileDownloadNameTest` |

## Role dashboards

| Status | Implemented and tested |
| --- | --- |
| Files | `GrowthDashboardService`, `growth/owner.blade.php` |
| Behavior | Owner metrics include overdue, proofs awaiting, ready-for-collection, balances, confirmed payments, estimated subscription monthly |
| Tests | `GrowthDashboardsTest` |
| Remaining | Dedicated assistant Growth dashboard still uses `/today` (by design) |

## Setup / roles

| Status | Implemented and tested |
| --- | --- |
| Behavior | First setup creates **Shop Owner** (not platform admin with company); billing owner-only |
| Tests | `SetupAdministratorTest` |

## Still deferred / blocked

| Item | Status |
| --- | --- |
| Manager / cashier / assistant extra seat prices | **Blocked** — env keys exist, charges disabled until set |
| Paystack recurring plan mutation for add-ons | **Partial** — one-time verified charges now; renew reconciliation later |
| Customer Paystack for print orders / fund holding | **Not implemented** |
| Paid WhatsApp/SMS send | **Not implemented** (click-to-WhatsApp links exist) |
| Separate Finishing / QC statuses | **Partial** — collapsed into Production next-action notes |

## Migrations (additive)

| Migration | Executed |
| --- | --- |
| `create_subscription_add_on_charges_table` | Yes — development `pgsql` |
| `create_staff_branch_assignments_table` (+ backfill from `users.branch_id`) | Yes |

No `migrate:fresh` / drop / truncate used.

## Test run (this change set)

```
php artisan test --compact \
  tests/Feature/PlanCatalogGrowthConfigTest.php \
  tests/Feature/BranchPendingAndLimitsTest.php \
  tests/Feature/GrowthStaffBillingCalculatorTest.php \
  tests/Feature/StaffBranchAssignmentTest.php \
  tests/Feature/OrderFileDownloadNameTest.php \
  tests/Feature/ProofBeforeProductionTest.php \
  tests/Feature/GrowthDashboardsTest.php \
  tests/Feature/EmailVerificationTest.php \
  tests/Feature/Auth/SetupAdministratorTest.php \
  tests/Feature/StaffInvitationTest.php \
  tests/Feature/PaystackSubscriptionBillingTest.php
```

Result: **42 passed** (190 assertions).
