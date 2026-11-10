<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('company_id')->constrained('branches')->nullOnDelete();
        });

        Schema::table('print_orders', function (Blueprint $table): void {
            $table->foreignId('assigned_to_user_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
            $table->decimal('deposit_override_percent', 5, 2)->nullable()->after('quoted_amount');
        });
    }

    public function down(): void
    {
        Schema::table('print_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_to_user_id');
            $table->dropColumn('deposit_override_percent');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
