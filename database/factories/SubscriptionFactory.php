<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'status' => SubscriptionStatus::Pending->value,
            'extra_branches' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Subscription $subscription): void {
            if (! $subscription->tenant_id) {
                $subscription->tenant_id = Company::factory()->create()->id;
            }
            if (! $subscription->plan_id) {
                $subscription->plan_id = Plan::factory()->starter()->create()->id;
            }
        });
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionStatus::Active->value,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'renews_at' => now()->addDays(30),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionStatus::Pending->value,
        ]);
    }
}
