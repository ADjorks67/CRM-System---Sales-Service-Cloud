<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_add_on_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('staff_branch_assignment_id')->nullable();
            $table->foreignId('initiated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 40);
            $table->string('role_slug', 40)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price_ghs', 15, 2);
            $table->decimal('amount_ghs', 15, 2);
            $table->string('currency', 3)->default('GHS');
            $table->string('reference', 120)->unique();
            $table->string('idempotency_key', 120)->unique();
            $table->string('status', 40)->default('pending');
            $table->string('paystack_access_code', 120)->nullable();
            $table->string('authorization_url', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_add_on_charges');
    }
};
