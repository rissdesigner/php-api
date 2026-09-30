<?php

namespace Database\Factories;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Models\Contact;
use App\Models\Sale;
use App\Models\SaleLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleLog>
 */
class SaleLogFactory extends Factory
{
    protected $model = SaleLog::class;

    public function definition(): array
    {
        $author = User::query()->inRandomOrder()->first() ?? User::factory()->create();

        return [
            'sale_id' => fn (): int => $this->sale($author)->id,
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

    public function reply(SaleLog $parent): static
    {
        return $this->state(fn (): array => [
            'sale_id' => $parent->sale_id,
            'parent_id' => $parent->id,
        ]);
    }

    private function sale(User $author): Sale
    {
        return Sale::query()->create([
            'slug' => sprintf('SE-%s-%06d', now()->format('y'), Sale::withTrashed()->count() + 1),
            'contact_id' => Contact::factory()->create()->id,
            'created_by' => $author->id,
        ]);
    }
}
