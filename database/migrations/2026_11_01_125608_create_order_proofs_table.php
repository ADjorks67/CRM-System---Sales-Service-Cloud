<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('print_order_id')->constrained('print_orders')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('disk', 40)->default('tenant_files');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('status', 40)->default('pending');
            $table->text('customer_comment')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'print_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_proofs');
    }
};
