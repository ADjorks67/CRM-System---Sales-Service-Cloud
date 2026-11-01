<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('reference', 32);
            $table->string('tracking_token', 64);
            $table->string('status', 40);
            $table->string('job_type', 80);
            $table->unsignedInteger('quantity')->default(1);
            $table->json('specifications')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamp('requested_deadline_at')->nullable();
            $table->timestamp('confirmed_deadline_at')->nullable();
            $table->decimal('quoted_amount', 15, 2)->nullable();
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->string('currency', 3)->default('GHS');
            $table->string('payment_status', 40)->default('unpaid');
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_text', 500)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reference']);
            $table->unique('tracking_token');
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'requested_deadline_at']);
            $table->index(['tenant_id', 'confirmed_deadline_at']);
            $table->index(['tenant_id', 'payment_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_orders');
    }
};
