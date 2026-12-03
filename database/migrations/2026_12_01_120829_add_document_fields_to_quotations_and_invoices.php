<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->string('public_token', 64)->nullable()->after('reference');
            $table->decimal('discount', 15, 2)->default(0)->after('total');
            $table->text('notes')->nullable()->after('valid_until');
            $table->foreignId('issued_by_user_id')->nullable()->after('sent_at')->constrained('users')->nullOnDelete();
            $table->string('signature_path')->nullable()->after('issued_by_user_id');

            $table->index(['tenant_id', 'public_token']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('public_token', 64)->nullable()->after('reference');
            $table->decimal('discount', 15, 2)->default(0)->after('total');
            $table->foreignId('issued_by_user_id')->nullable()->after('due_at')->constrained('users')->nullOnDelete();
            $table->string('signature_path')->nullable()->after('issued_by_user_id');

            $table->index(['tenant_id', 'public_token']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'public_token']);
            $table->dropConstrainedForeignId('issued_by_user_id');
            $table->dropColumn(['public_token', 'discount', 'notes', 'signature_path']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'public_token']);
            $table->dropConstrainedForeignId('issued_by_user_id');
            $table->dropColumn(['public_token', 'discount', 'signature_path']);
        });
    }
};
