<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->string('job_type', 80);
            $table->string('label', 120);
            $table->decimal('unit_price', 15, 2);
            $table->string('unit', 40)->default('each');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'job_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
    }
};
