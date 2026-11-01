<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderPayment>
 */
class OrderPaymentFactory extends Factory
{
    protected $model = OrderPayment::class;

    public function definition(): array
    {
        return [
            'amount' => fake()->randomFloat(2, 10, 500),
            'currency' => 'GHS',
            'method' => PaymentMethod::Cash,
            'paid_at' => now(),
            'recording_status' => PaymentRecordingStatus::Recorded,
            'gateway' => 'manual',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (OrderPayment $payment): void {
            if (! $payment->print_order_id) {
                $order = PrintOrder::factory()->create();
                $payment->print_order_id = $order->id;
                $payment->tenant_id = $order->tenant_id;
            } elseif (! $payment->tenant_id) {
                $order = PrintOrder::withoutGlobalScopes()->find($payment->print_order_id);
                $payment->tenant_id = $order?->tenant_id;
            }
        });
    }
}
