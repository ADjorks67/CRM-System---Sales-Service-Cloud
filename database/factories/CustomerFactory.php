<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Customer;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        $phone = '0'.fake()->randomElement(['24', '54', '20']).fake()->numerify('#######');

        return [
            'tenant_id' => Company::factory(),
            'name' => fake()->name(),
            'phone' => $phone,
            'phone_normalized' => Phone::normalizeGhana($phone),
            'email' => fake()->safeEmail(),
        ];
    }
}
