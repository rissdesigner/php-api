<?php

namespace Database\Factories;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Models\User;
use App\Models\UserLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserLog>
 */
class UserLogFactory extends Factory
{
    protected $model = UserLog::class;

    public function definition(): array
    {
        $subject = User::query()->inRandomOrder()->first() ?? User::factory()->create();
        $author = User::query()->inRandomOrder()->first() ?? User::factory()->create();

        return [
            'user_id' => $subject->id,
            'parent_id' => null,
            'name' => fake()->realText(50),
            'type' => fake()->randomElement(LogVisibility::cases()),
            'priority' => fake()->randomElement(LogPriority::cases()),
            'score' => fake()->optional(0.7)->numberBetween(1, 5),
            'description' => fake()->optional()->sentence(),
            'comment' => fake()->optional()->paragraph(),
            'created_by' => $author->id,
            'updated_by' => $author->id,
        ];
    }

    public function reply(UserLog $parent): static
    {
        return $this->state(fn (): array => [
            'user_id' => $parent->user_id,
            'parent_id' => $parent->id,
        ]);
    }
}
