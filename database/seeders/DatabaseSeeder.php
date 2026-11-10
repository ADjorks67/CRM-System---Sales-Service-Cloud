<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            PicklistSeeder::class,
        ]);

        // RL-ROL-011: never seed demo CRM accounts or sample CRM data in production.
        if (! app()->environment('production')) {
            $this->call([
                DemoUserSeeder::class,
            ]);
        }

        if (app()->environment('local')) {
            $this->call([
                DemoCrmDataSeeder::class,
            ]);
        }
    }
}
