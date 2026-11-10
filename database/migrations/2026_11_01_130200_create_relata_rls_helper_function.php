<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RLS preparation (RL-TEN-002).
 *
 * Application tenancy remains authoritative via TenantScope. This migration only
 * installs a helper used when a non-bypass PostgreSQL role is provisioned outside
 * of migrations. Do not claim RLS is enforced until the app role + policies are
 * verified in staging (see docs/RELATA_RLS.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION relata_current_tenant_id() RETURNS bigint AS $$
                SELECT NULLIF(current_setting('app.current_tenant_id', true), '')::bigint;
            $$ LANGUAGE sql STABLE;
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('DROP FUNCTION IF EXISTS relata_current_tenant_id();');
    }
};
