<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Enable PostgreSQL RLS on Relata tenant tables (RL-TEN-002).
 *
 * Policies use relata_current_tenant_id(). When the GUC is empty (console,
 * migrations), rows remain visible so artisan can run. SetTenantContext sets
 * the GUC for authenticated Relata web requests. FORCE ROW LEVEL SECURITY
 * applies even to the table owner.
 *
 * Ops still should point production at a non-superuser role; see docs/RELATA_RLS.md.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'branches',
        'customers',
        'print_orders',
        'order_files',
        'order_payments',
        'order_status_histories',
        'order_proofs',
        'customer_reminders',
        'price_list_items',
        'blocked_phones',
        'subscriptions',
        'subscription_checkouts',
        'subscription_add_on_charges',
        'staff_invitations',
        'staff_branch_assignments',
        'quotations',
        'invoices',
        'shop_report_presets',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables as $table) {
            if (! $this->tableExists($table)) {
                continue;
            }

            DB::unprepared("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::unprepared("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::unprepared("DROP POLICY IF EXISTS relata_tenant_isolation ON {$table}");
            DB::unprepared(<<<SQL
                CREATE POLICY relata_tenant_isolation ON {$table}
                    FOR ALL
                    USING (
                        relata_current_tenant_id() IS NULL
                        OR tenant_id = relata_current_tenant_id()
                    )
                    WITH CHECK (
                        relata_current_tenant_id() IS NULL
                        OR tenant_id = relata_current_tenant_id()
                    )
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables as $table) {
            if (! $this->tableExists($table)) {
                continue;
            }

            DB::unprepared("DROP POLICY IF EXISTS relata_tenant_isolation ON {$table}");
            DB::unprepared("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::unprepared("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }

    private function tableExists(string $table): bool
    {
        return (bool) DB::selectOne(
            'select 1 from information_schema.tables where table_schema = current_schema() and table_name = ?',
            [$table]
        );
    }
};
