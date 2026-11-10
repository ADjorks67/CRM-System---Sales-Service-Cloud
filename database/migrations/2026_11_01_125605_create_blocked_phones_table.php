<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->string('phone_normalized', 40);
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'phone_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_phones');
    }
};
