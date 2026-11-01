<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('print_order_id')->constrained('print_orders')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('GHS');
            $table->string('method', 40);
            $table->timestamp('paid_at');
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->string('recording_status', 40)->default('recorded');
            $table->string('gateway', 40)->default('manual');
            $table->timestamps();

            $table->index(['tenant_id', 'print_order_id']);
            $table->index(['tenant_id', 'recording_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
    }
};
