<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('accepted_terms_version', 40)->nullable()->after('signature_path');
            $table->timestamp('accepted_terms_at')->nullable()->after('accepted_terms_version');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->string('accepted_terms_version', 40)->nullable();
            $table->timestamp('accepted_terms_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['accepted_terms_version', 'accepted_terms_at']);
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['accepted_terms_version', 'accepted_terms_at']);
        });
    }
};
