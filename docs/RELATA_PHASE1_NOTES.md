# Relata Phase 0–1 engineering notes

## Database

- Configured and verified locally: `DB_CONNECTION=pgsql`, live driver `pgsql`, PostgreSQL 17.11.
- Staging was not verified in this pass (no staging credentials/access).
- MySQL leftovers: default `mysql` connection block remains in `config/database.php` (Laravel skeleton). Prefer `pgsql` only. Column type `unsignedBigInteger` appears in older migrations and is portable.

## Tenant isolation

- `TenantContext` (singleton) + `TenantScope` + `BelongsToTenant` trait.
- `SetTenantContext` middleware on authenticated Relata routes (`/today`, setup wizard, poll API).
- Public order/tracking resolves shop by **slug**, then constrains by `tenant_id` with `withoutGlobalScopes()` only on that trusted path.
- **RLS status: prepared, not enforced.** Application-level scoping is active and tested. Helper `relata_current_tenant_id()` + per-request `set_config('app.current_tenant_id')` ship in code. Full RLS still requires a non-bypass DB role and verified policies — see `docs/RELATA_RLS.md`.

## Storage

- Disk `tenant_files`: private local root `storage/app/tenant-files` by default.
- Production: set `TENANT_FILES_DRIVER=s3` plus R2/B2-compatible endpoint env vars (see `.env.example`).
- Paths: `tenants/{storage_hash}/orders/{tracking_token}/files/{id}` — hash is not authorization.

## Payments

- `PaymentGateway` contract + `ManualPaymentGateway` (Starter).
- `PaystackGateway` stub throws; Growth integration point only.
