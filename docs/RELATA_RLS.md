# Relata PostgreSQL RLS (RL-TEN-002)

## Status

**Not claimed complete.** Application tenancy (`TenantContext` + `TenantScope` + `BelongsToTenant`) is the enforced boundary today.

## Prepared pieces

- Migration installs `relata_current_tenant_id()` helper (pgsql only).
- `SetTenantContext` calls `set_config('app.current_tenant_id', …, true)` per authenticated Relata request.

## Remaining ops work (staging)

1. Create a non-bypass role (not table owner / not superuser).
2. `GRANT` CRUD on Relata tables to that role; revoke from public.
3. `ALTER TABLE … ENABLE ROW LEVEL SECURITY` and add policies using `relata_current_tenant_id()`.
4. Point the app `DB_USERNAME` at that role.
5. Pest: cross-tenant `SELECT` as the app role must return zero rows even with `withoutGlobalScopes()` when session GUC is set for another tenant.

Do not mark RL-TEN-002 green until step 5 passes on staging with connection pooling verified.
