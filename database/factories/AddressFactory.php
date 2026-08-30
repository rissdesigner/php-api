<?php

namespace Database\Factories;

use App\Enums\AddressType;
use App\Models\Address;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    public function definition(): array
    {
        $state = State::query()->inRandomOrder()->first() ?? State::factory()->create();

        return [
            'type' => fake()->randomElement(AddressType::cases())->value,
            'line_1' => fake()->streetAddress(),
            'line_2' => fake()->optional()->secondaryAddress(),
            'neighborhood' => fake()->optional()->streetName(),
            'city' => fake()->city(),
            'municipality' => fake()->optional()->city(),
            'zip_code' => fake()->postcode(),
            'country_id' => $state->country_id,
            'state_id' => $state->id,
            'updated_by' => null,
        ];
    }
}
