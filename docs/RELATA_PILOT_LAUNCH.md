# Relata pilot, launch, and Growth ops

## Phase 3 — Real pilot (5–10 shops)

Track against product spec section 22:

| Metric | How to capture |
|---|---|
| Orders created / completed | `print_orders` by tenant/week |
| Time to first confirmed price | status history timestamps |
| Payment claim → confirm lag | `order_payments` awaiting → confirmed |
| Upload failures | application log + support notes |
| Slow-network uploads | manual test on 3G throttle |

### Restore drill (RL-OPS-001)

1. Take a logical backup (`pg_dump`) of staging.
2. Restore into a scratch database.
3. Confirm a known shop slug, order reference, and one artwork path on `tenant_files` (or S3) are readable.
4. Record date, operator, and duration in the ops log. Do not skip this before paid launch.

## Phase 4 — Paid launch + legal

- Publish public Starter price (default working figure GH₵ 60/month until pricing final).
- Manual Relata subscription billing via platform admin until Paystack subscriptions.
- Record Ghana Data Protection Commission registration status and support contact on Terms/Privacy.
- Ensure `/privacy`, `/terms`, and `/data-requests` are linked from welcome/footer.

## Phase 5 — Growth engineering shipped in code

- `POST /webhooks/paystack` verifies HMAC when `PAYSTACK_SECRET_KEY` is set; otherwise returns ignored.
- Nullable `provider*` columns on `order_payments`.
- `quotations` table + staff index/create draft.
- Controlled email: do not auto-send customer mail until an explicit shop opt-in and mail driver are configured; use prepared WhatsApp `wa.me` links in Starter.
