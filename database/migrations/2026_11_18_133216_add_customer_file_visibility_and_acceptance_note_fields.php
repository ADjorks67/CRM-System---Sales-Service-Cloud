<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('order_files', function (Blueprint $table): void {
            $table->string('visibility', 32)->default('internal');
            $table->string('customer_label', 32)->nullable();
            $table->index(['tenant_id', 'print_order_id', 'visibility']);
        });

        DB::table('order_files')->where('source', 'customer')->update(['visibility' => 'customer_upload']);

        Schema::table('print_orders', function (Blueprint $table): void {
            $table->text('customer_note')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('print_orders', function (Blueprint $table): void {
            $table->dropColumn('customer_note');
        });

        Schema::table('order_files', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'print_order_id', 'visibility']);
            $table->dropColumn(['visibility', 'customer_label']);
        });
    }
};
