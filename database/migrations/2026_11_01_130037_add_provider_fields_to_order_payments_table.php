<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_payments', function (Blueprint $table) {
            $table->string('provider', 40)->nullable()->after('gateway');
            $table->string('provider_reference', 120)->nullable()->after('provider');
            $table->json('provider_payload')->nullable()->after('provider_reference');
        });
    }

    public function down(): void
    {
        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropColumn(['provider', 'provider_reference', 'provider_payload']);
        });
    }
};
