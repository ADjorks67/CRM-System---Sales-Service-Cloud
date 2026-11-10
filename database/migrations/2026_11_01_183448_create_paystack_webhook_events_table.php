<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paystack_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 191)->unique();
            $table->string('event_type', 80);
            $table->string('reference', 120)->nullable()->index();
            $table->string('processing_status', 40)->default('processed');
            $table->foreignId('subscription_checkout_id')->nullable()->constrained('subscription_checkouts')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->json('payload_summary')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['event_type', 'processed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paystack_webhook_events');
    }
};
