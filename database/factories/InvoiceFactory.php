<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        $total = fake()->randomFloat(2, 50, 500);

        return [
            'tenant_id' => Company::factory(),
            'reference' => 'INV-'.Str::upper(Str::random(6)),
            'status' => 'draft',
            'subtotal' => $total,
            'total' => $total,
            'currency' => 'GHS',
            'line_items' => [
                ['description' => 'Print job', 'qty' => 1, 'unit_price' => $total],
            ],
        ];
    }
}
