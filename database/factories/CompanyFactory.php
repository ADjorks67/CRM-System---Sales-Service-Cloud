<?php

namespace Database\Factories;

use App\Models\Company;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'storage_hash' => hash('sha256', (string) Str::uuid()),
            'phone' => '024'.fake()->numerify('#######'),
            'setup_completed' => true,
            'orders_paused' => false,
            'settings' => [],
        ];
    }

    public function withActiveSubscription(): static
    {
        return $this->afterCreating(function (Company $company): void {
            app(EntitlementService::class)->ensureStarterSubscription($company);
        });
    }
}
