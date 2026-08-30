<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactPhone>
 */
class ContactPhoneFactory extends Factory
{
    public function definition(): array
    {
        return [
            'country_id' => Country::factory(),
            'phone' => fake()->numerify('##########'),
            'type' => fake()->randomElement(['personal', 'business']),
            'main' => false,
            'description' => fake()->optional()->sentence(),
            'contact_id' => Contact::factory(),
            'updated_by' => null,
        ];
    }
}
