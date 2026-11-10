<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('tier', 40)->default('starter')->after('code');
            $table->string('currency', 3)->default('GHS')->after('price_ghs');
            $table->string('billing_interval', 40)->default('monthly')->after('currency');
            $table->boolean('checkout_enabled')->default(false)->after('is_active');
            $table->json('features')->nullable()->after('checkout_enabled');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('starts_at')->nullable()->after('status');
            $table->timestamp('ends_at')->nullable()->after('starts_at');
            $table->timestamp('cancelled_at')->nullable()->after('ends_at');
            $table->string('paystack_customer_code', 120)->nullable()->after('cancelled_at');
            $table->string('last_payment_reference', 120)->nullable()->after('paystack_customer_code');
            $table->index(['tenant_id', 'status']);
        });

        // Seed / upgrade known plan rows without deleting existing subscriptions.
        if (Schema::hasTable('plans')) {
            $starterId = DB::table('plans')->where('code', 'starter')->value('id');
            if ($starterId) {
                DB::table('plans')->where('id', $starterId)->update([
                    'tier' => 'starter',
                    'currency' => 'GHS',
                    'billing_interval' => 'monthly',
                    'checkout_enabled' => true,
                    'price_ghs' => DB::table('plans')->where('id', $starterId)->value('price_ghs') ?: 60,
                    'updated_at' => now(),
                ]);
            }

            $growthId = DB::table('plans')->where('code', 'growth')->value('id');
            if ($growthId === null) {
                DB::table('plans')->insert([
                    'code' => 'growth',
                    'tier' => 'growth',
                    'name' => 'Growth',
                    'branch_limit' => 5,
                    'storage_limit_gb' => 25,
                    'monthly_order_limit' => 2000,
                    'price_ghs' => 0,
                    'currency' => 'GHS',
                    'billing_interval' => 'monthly',
                    'is_active' => true,
                    'checkout_enabled' => false,
                    'features' => json_encode(['extra_branches', 'formal_quotations', 'staff_roles']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('plans')->where('id', $growthId)->update([
                    'tier' => 'growth',
                    'currency' => 'GHS',
                    'billing_interval' => 'monthly',
                    'checkout_enabled' => false,
                    'updated_at' => now(),
                ]);
            }

            DB::table('plans')->where('code', 'starter')->update([
                'features' => json_encode([
                    'one_branch',
                    'public_orders',
                    'artwork_uploads',
                    'manual_payments',
                    'tracking',
                    'whatsapp',
                    'basic_dashboard',
                ]),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropColumn([
                'starts_at',
                'ends_at',
                'cancelled_at',
                'paystack_customer_code',
                'last_payment_reference',
            ]);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn([
                'tier',
                'currency',
                'billing_interval',
                'checkout_enabled',
                'features',
            ]);
        });
    }
};
