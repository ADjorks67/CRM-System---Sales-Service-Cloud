<?php

namespace Database\Factories;

use App\Enums\PrintOrderStatus;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderStatusHistory>
 */
class OrderStatusHistoryFactory extends Factory
{
    protected $model = OrderStatusHistory::class;

    public function definition(): array
    {
        return [
            'from_status' => null,
            'to_status' => PrintOrderStatus::NewRequest,
            'note' => 'Created',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (OrderStatusHistory $history): void {
            if (! $history->print_order_id) {
                $order = PrintOrder::factory()->create();
                $history->print_order_id = $order->id;
                $history->tenant_id = $order->tenant_id;
            } elseif (! $history->tenant_id) {
                $order = PrintOrder::withoutGlobalScopes()->find($history->print_order_id);
                $history->tenant_id = $order?->tenant_id;
            }
        });
    }
}
