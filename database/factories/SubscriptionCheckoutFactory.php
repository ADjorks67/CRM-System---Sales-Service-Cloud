<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Plan;
use App\Models\SubscriptionCheckout;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionCheckout>
 */
class SubscriptionCheckoutFactory extends Factory
{
    protected $model = SubscriptionCheckout::class;

    public function definition(): array
    {
        return [
            'reference' => 'relata_sub_'.Str::lower(Str::random(12)),
            'status' => 'pending',
            'amount' => 60,
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'metadata' => [],
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (SubscriptionCheckout $checkout): void {
            if (! $checkout->tenant_id) {
                $checkout->tenant_id = Company::factory()->create()->id;
            }
            if (! $checkout->plan_id) {
                $checkout->plan_id = Plan::factory()->starter()->create()->id;
            }
        });
    }
}
