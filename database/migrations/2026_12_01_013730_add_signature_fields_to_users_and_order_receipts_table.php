<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('signature_path')->nullable()->after('must_change_password');
        });

        Schema::table('order_receipts', function (Blueprint $table): void {
            $table->foreignId('signed_by_user_id')->nullable()->after('issued_by_user_id')
                ->constrained('users')->nullOnDelete();
            $table->string('signature_path')->nullable()->after('signed_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_receipts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('signed_by_user_id');
            $table->dropColumn('signature_path');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('signature_path');
        });
    }
};
