<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('print_orders', function (Blueprint $table): void {
            $table->timestamp('customer_view_reviewed_at')->nullable()->after('customer_note');
            $table->foreignId('customer_view_reviewed_by_user_id')
                ->nullable()
                ->after('customer_view_reviewed_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('customer_view_fingerprint', 64)->nullable()->after('customer_view_reviewed_by_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('print_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_view_reviewed_by_user_id');
            $table->dropColumn(['customer_view_reviewed_at', 'customer_view_fingerprint']);
        });
    }
};
