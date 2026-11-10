<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Quotation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    protected $model = Quotation::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Company::factory(),
            'reference' => 'QT-'.Str::upper(Str::random(6)),
            'status' => 'draft',
            'subtotal' => 100,
            'total' => 100,
            'currency' => 'GHS',
            'line_items' => [],
            'valid_until' => now()->addDays(14),
        ];
    }
}
