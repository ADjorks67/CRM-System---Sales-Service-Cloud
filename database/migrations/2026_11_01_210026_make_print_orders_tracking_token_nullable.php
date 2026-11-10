<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE print_orders ALTER COLUMN tracking_token DROP NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE print_orders ALTER COLUMN tracking_token SET NOT NULL');
    }
};
