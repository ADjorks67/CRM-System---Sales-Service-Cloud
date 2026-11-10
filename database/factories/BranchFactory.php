<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        $name = fake()->company().' Branch';

        return [
            'tenant_id' => Company::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'is_primary' => true,
            'status' => 'live',
            'activated_at' => now(),
            'phone' => '024'.fake()->numerify('#######'),
            'city' => 'Accra',
        ];
    }
}
