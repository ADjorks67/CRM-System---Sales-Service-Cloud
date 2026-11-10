<?php

namespace Database\Factories;

use App\Models\OrderFile;
use App\Models\PrintOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderFile>
 */
class OrderFileFactory extends Factory
{
    protected $model = OrderFile::class;

    public function definition(): array
    {
        return [
            'disk' => 'tenant_files',
            'path' => 'tenants/example/orders/token/files/1.pdf',
            'original_name' => 'artwork.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'kind' => 'artwork',
            'source' => 'shop',
        ];
    }

    public function fromCustomer(): static
    {
        return $this->state(fn (): array => ['source' => 'customer']);
    }

    public function configure(): static
    {
        return $this->afterMaking(function (OrderFile $file): void {
            if (! $file->print_order_id) {
                $order = PrintOrder::factory()->create();
                $file->print_order_id = $order->id;
                $file->tenant_id = $order->tenant_id;
            } elseif (! $file->tenant_id) {
                $order = PrintOrder::withoutGlobalScopes()->find($file->print_order_id);
                $file->tenant_id = $order?->tenant_id;
            }
        });
    }
}
