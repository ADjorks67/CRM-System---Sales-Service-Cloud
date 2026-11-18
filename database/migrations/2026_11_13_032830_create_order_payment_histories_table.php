<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_payment_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('order_payment_id')->constrained('order_payments')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'order_payment_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('ALTER TABLE order_payment_histories ENABLE ROW LEVEL SECURITY');
            DB::unprepared('ALTER TABLE order_payment_histories FORCE ROW LEVEL SECURITY');
            DB::unprepared(<<<'SQL'
                CREATE POLICY relata_tenant_isolation ON order_payment_histories
                    FOR ALL
                    USING (relata_current_tenant_id() IS NULL OR tenant_id = relata_current_tenant_id())
                    WITH CHECK (relata_current_tenant_id() IS NULL OR tenant_id = relata_current_tenant_id())
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP POLICY IF EXISTS relata_tenant_isolation ON order_payment_histories');
            DB::unprepared('ALTER TABLE order_payment_histories NO FORCE ROW LEVEL SECURITY');
            DB::unprepared('ALTER TABLE order_payment_histories DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('order_payment_histories');
    }
};
