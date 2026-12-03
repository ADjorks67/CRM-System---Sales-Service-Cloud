<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('print_order_id')->constrained('print_orders')->cascadeOnDelete();
            $table->string('receipt_number', 20);
            $table->string('status', 20)->default('issued');
            $table->timestamp('issued_at');
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('supersedes_receipt_id')->nullable()->constrained('order_receipts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_number']);
            $table->index(['print_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_receipts');
    }
};
