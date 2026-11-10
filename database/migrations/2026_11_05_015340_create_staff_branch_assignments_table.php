<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_branch_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'branch_id', 'role_id']);
            $table->index(['tenant_id', 'branch_id', 'is_active']);
            $table->index(['tenant_id', 'role_id', 'is_active']);
        });

        if (Schema::hasColumn('subscription_add_on_charges', 'staff_branch_assignment_id')) {
            Schema::table('subscription_add_on_charges', function (Blueprint $table): void {
                $table->foreign('staff_branch_assignment_id')
                    ->references('id')
                    ->on('staff_branch_assignments')
                    ->nullOnDelete();
            });
        }

        $users = DB::table('users')
            ->whereNotNull('company_id')
            ->whereNotNull('branch_id')
            ->whereNotNull('role_id')
            ->get(['id', 'company_id', 'branch_id', 'role_id']);

        foreach ($users as $user) {
            DB::table('staff_branch_assignments')->insertOrIgnore([
                'tenant_id' => $user->company_id,
                'user_id' => $user->id,
                'branch_id' => $user->branch_id,
                'role_id' => $user->role_id,
                'is_active' => true,
                'activated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('subscription_add_on_charges', 'staff_branch_assignment_id')) {
            Schema::table('subscription_add_on_charges', function (Blueprint $table): void {
                $table->dropForeign(['staff_branch_assignment_id']);
            });
        }

        Schema::dropIfExists('staff_branch_assignments');
    }
};
