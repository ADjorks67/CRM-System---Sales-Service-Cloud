<?php

namespace Database\Factories;

use App\Models\OrderProof;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderProof>
 */
class OrderProofFactory extends Factory
{
    protected $model = OrderProof::class;

    public function definition(): array
    {
        return [
            'version' => 1,
            'disk' => 'tenant_files',
            'path' => 'tenants/example/proofs/1.jpg',
            'original_name' => 'proof.jpg',
            'status' => 'pending',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (OrderProof $proof): void {
            if (! $proof->print_order_id) {
                $order = PrintOrder::factory()->create();
                $proof->print_order_id = $order->id;
                $proof->tenant_id = $order->tenant_id;
            } elseif (! $proof->tenant_id) {
                $order = PrintOrder::withoutGlobalScopes()->find($proof->print_order_id);
                $proof->tenant_id = $order?->tenant_id;
            }
        });
    }
}
