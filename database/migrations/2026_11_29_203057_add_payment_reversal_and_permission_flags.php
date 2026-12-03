<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('can_decide_payments')->default(false)->after('is_active');
            $table->boolean('can_reverse_payments')->default(false)->after('can_decide_payments');
        });

        Schema::table('order_payments', function (Blueprint $table): void {
            $table->string('entry_type', 20)->default('payment')->after('gateway');
            $table->foreignId('reverses_payment_id')
                ->nullable()
                ->after('entry_type')
                ->constrained('order_payments')
                ->nullOnDelete();
            $table->index('reverses_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_payments', function (Blueprint $table): void {
            $table->dropIndex(['reverses_payment_id']);
            $table->dropConstrainedForeignId('reverses_payment_id');
            $table->dropColumn('entry_type');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['can_decide_payments', 'can_reverse_payments']);
        });
    }
};
