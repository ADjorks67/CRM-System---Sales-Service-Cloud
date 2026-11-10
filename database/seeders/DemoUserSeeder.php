<?php

namespace Database\Seeders;

use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use App\Services\PasswordHistoryService;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        // RL-ROL-011: demo CRM accounts must never land in production seeds.
        if (app()->environment('production')) {
            return;
        }

        $password = 'Password1!';
        $history = app(PasswordHistoryService::class);

        $users = [
            ['email' => 'admin@crm.test', 'name' => 'Platform Administrator', 'slug' => RoleSlug::SystemAdministrator],
        ];

        // Legacy CRM demo users only in local development.
        if (app()->environment('local')) {
            $users = array_merge($users, [
                ['email' => 'sales.manager@crm.test', 'name' => 'Sales Manager', 'slug' => RoleSlug::SalesManager],
                ['email' => 'sales.rep@crm.test', 'name' => 'Sales Representative', 'slug' => RoleSlug::SalesRepresentative],
                ['email' => 'service.rep@crm.test', 'name' => 'Service Representative', 'slug' => RoleSlug::ServiceRepresentative],
                ['email' => 'readonly@crm.test', 'name' => 'Read-Only User', 'slug' => RoleSlug::ReadOnlyUser],
            ]);
        }

        foreach ($users as $row) {
            $role = Role::query()->where('slug', $row['slug']->value)->firstOrFail();

            $user = User::query()->updateOrCreate(
                ['email' => $row['email']],
                [
                    'name' => $row['name'],
                    'password' => $password,
                    'role_id' => $role->id,
                    'is_active' => true,
                    'email_verified_at' => now(),
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                ],
            );

            if ($user->passwordHistories()->count() === 0) {
                $history->store($user, $password);
            }
        }
    }
}
