<?php

namespace Database\Factories;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactLog>
 */
class ContactLogFactory extends Factory
{
    protected $model = ContactLog::class;

    public function definition(): array
    {
        $author = User::query()->inRandomOrder()->first() ?? User::factory()->create();

        return [
            'contact_id' => Contact::factory(),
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

    public function reply(ContactLog $parent): static
    {
        return $this->state(fn (): array => [
            'contact_id' => $parent->contact_id,
            'parent_id' => $parent->id,
        ]);
    }
}
