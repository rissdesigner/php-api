<?php

namespace Database\Factories;

use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Country>
 */
class CountryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->country(),
            'slug' => strtoupper(fake()->unique()->lexify('??')),
            'calling_code' => (string) fake()->numberBetween(1, 999),
        ];
    }
}
