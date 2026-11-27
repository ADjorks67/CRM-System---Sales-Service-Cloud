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
        // Demo accounts must never land in production seeds.
        if (app()->environment('production')) {
            return;
        }

        $password = 'Password1!';
        $history = app(PasswordHistoryService::class);

        $users = [
            ['email' => 'admin@relata.test', 'name' => 'Platform Administrator', 'slug' => RoleSlug::SystemAdministrator],
        ];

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
