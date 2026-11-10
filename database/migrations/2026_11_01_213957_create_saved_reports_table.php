<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_report_presets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('report_key', 80);
            $table->json('filters')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'report_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_report_presets');
    }
};
