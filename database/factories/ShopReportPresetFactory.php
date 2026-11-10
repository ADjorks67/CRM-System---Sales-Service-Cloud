<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\ShopReportPreset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopReportPreset>
 */
class ShopReportPresetFactory extends Factory
{
    protected $model = ShopReportPreset::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Company::factory(),
            'user_id' => User::factory(),
            'name' => fake()->words(3, true),
            'report_key' => 'insights',
            'filters' => ['period' => 'month'],
        ];
    }
}
