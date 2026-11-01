<?php

namespace Database\Factories;

use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PrintOrder>
 */
class PrintOrderFactory extends Factory
{
    protected $model = PrintOrder::class;

    public function definition(): array
    {
        return [
            'reference' => 'RL-'.Str::upper(Str::random(4)),
            'tracking_token' => Str::random(48),
            'status' => PrintOrderStatus::NewRequest,
            'job_type' => fake()->randomElement(['document_printing', 'business_cards', 'banner', 'photocopy']),
            'quantity' => fake()->numberBetween(1, 100),
            'instructions' => fake()->optional()->sentence(),
            'requested_deadline_at' => now()->addDay(),
            'currency' => 'GHS',
            'payment_status' => 'unpaid',
            'amount_paid' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (PrintOrder $order): void {
            if (! $order->tenant_id) {
                $order->tenant_id = Company::factory()->create()->id;
            }

            $tenantId = (int) $order->tenant_id;

            if (! $order->branch_id) {
                $order->branch_id = Branch::factory()->create(['tenant_id' => $tenantId])->id;
            }

            if (! $order->customer_id) {
                $order->customer_id = Customer::factory()->create(['tenant_id' => $tenantId])->id;
            }
        });
    }
}
