<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => 'test-'.fake()->unique()->slug(2),
            'name' => fake()->unique()->words(2, true),
            'name_es' => fake()->unique()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'description_es' => fake()->optional()->sentence(),
            'sort_order' => 0,
        ];
    }
}
