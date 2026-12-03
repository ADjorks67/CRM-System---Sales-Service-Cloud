<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Proofs and receipts have their own dedicated sections now, so the
     * Files label dropdown only offers finished_work and other. Files
     * already labelled proof or receipt are remapped to other; the
     * original label text is not needed for display or logic.
     */
    public function up(): void
    {
        DB::table('order_files')
            ->whereIn('customer_label', ['proof', 'receipt'])
            ->update(['customer_label' => 'other']);
    }

    public function down(): void
    {
        // Labels were collapsed to 'other'; the original values cannot be
        // restored, so down() intentionally does nothing.
    }
};
