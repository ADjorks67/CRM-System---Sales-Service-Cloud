<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('slug', 80)->nullable()->unique()->after('name');
            $table->string('storage_hash', 64)->nullable()->unique()->after('slug');
            $table->string('phone', 40)->nullable()->after('storage_hash');
            $table->boolean('setup_completed')->default(false)->after('phone');
            $table->boolean('orders_paused')->default(false)->after('setup_completed');
            $table->json('settings')->nullable()->after('orders_paused');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'slug',
                'storage_hash',
                'phone',
                'setup_completed',
                'orders_paused',
                'settings',
            ]);
        });
    }
};
