<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_orders', function (Blueprint $table): void {
            $table->text('voice_note_summary')->nullable()->after('customer_note');
        });
    }

    public function down(): void
    {
        Schema::table('print_orders', function (Blueprint $table): void {
            $table->dropColumn('voice_note_summary');
        });
    }
};
