# Relata PostgreSQL RLS (RL-TEN-002)

## Status

**Partially enforced in development.** Application tenancy (`TenantContext` + `TenantScope` + `BelongsToTenant`) remains the primary boundary. PostgreSQL RLS is now enabled with `FORCE` on Relata tenant tables when the database driver is `pgsql`.

## What ships in-repo

- `relata_current_tenant_id()` helper (earlier migration).
- `SetTenantContext` sets `app.current_tenant_id` per authenticated Relata request.
- Migration `2026_11_10_142800_enable_relata_row_level_security` enables RLS + FORCE and creates `relata_tenant_isolation` policies.
- Policy rule: when the GUC is empty (console / migrations), rows stay visible; when set, `tenant_id` must match.

## Remaining ops work (staging / production)

1. Create a non-bypass role (not table owner / not superuser) if you want defence beyond FORCE-on-owner.
2. `GRANT` CRUD on Relata tables to that role; revoke from public.
3. Point the app `DB_USERNAME` at that role.
4. Confirm connection pooling preserves `set_config(..., true)` for the request lifetime.
5. Pest/staging check: with GUC set to tenant A, a raw `SELECT` for tenant B returns zero rows.

Do not mark RL-TEN-002 fully green for paid launch until step 5 passes on staging.
