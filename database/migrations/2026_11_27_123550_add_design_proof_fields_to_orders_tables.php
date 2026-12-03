<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_proofs', function (Blueprint $table): void {
            $table->text('note')->nullable()->after('original_name');
            $table->string('preview_url', 2048)->nullable()->after('note');
            $table->timestamp('sent_at')->nullable()->after('responded_at');
        });

        Schema::table('order_files', function (Blueprint $table): void {
            $table->foreignId('order_proof_id')
                ->nullable()
                ->after('print_order_id')
                ->constrained('order_proofs')
                ->nullOnDelete();
            $table->index(['tenant_id', 'order_proof_id']);
        });
    }

    public function down(): void
    {
        Schema::table('order_files', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'order_proof_id']);
            $table->dropConstrainedForeignId('order_proof_id');
        });

        Schema::table('order_proofs', function (Blueprint $table): void {
            $table->dropColumn(['note', 'preview_url', 'sent_at']);
        });
    }
};
