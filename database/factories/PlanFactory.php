<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'code' => 'plan_'.fake()->unique()->lexify('????'),
            'tier' => 'starter',
            'name' => 'Test Plan',
            'branch_limit' => 1,
            'storage_limit_gb' => 5,
            'monthly_order_limit' => 300,
            'staff_limit' => 1,
            'price_ghs' => 60,
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'is_active' => true,
            'checkout_enabled' => true,
            'features' => ['public_orders'],
        ];
    }

    public function starter(): static
    {
        return $this->state(fn (): array => [
            'code' => 'starter',
            'tier' => 'starter',
            'name' => 'Starter',
            'price_ghs' => 60,
            'checkout_enabled' => true,
        ]);
    }

    public function growth(?float $price = null): static
    {
        return $this->state(fn (): array => [
            'code' => 'growth',
            'tier' => 'growth',
            'name' => 'Growth',
            'branch_limit' => 5,
            'storage_limit_gb' => 25,
            'monthly_order_limit' => 2000,
            'staff_limit' => 10,
            'price_ghs' => $price ?? 0,
            'checkout_enabled' => $price !== null && $price > 0,
        ]);
    }
}
