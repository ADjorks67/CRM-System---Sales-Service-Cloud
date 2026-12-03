<?php

namespace Database\Factories;

use App\Models\OrderReceipt;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderReceipt>
 */
class OrderReceiptFactory extends Factory
{
    protected $model = OrderReceipt::class;

    public function definition(): array
    {
        return [
            'print_order_id' => PrintOrder::factory(),
            'receipt_number' => 'RC-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 4, '0', STR_PAD_LEFT),
            'status' => 'issued',
            'issued_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (OrderReceipt $receipt): void {
            if (! $receipt->tenant_id) {
                $order = PrintOrder::withoutGlobalScopes()->find($receipt->print_order_id);
                $receipt->tenant_id = $order?->tenant_id;
            }
        });
    }
}
