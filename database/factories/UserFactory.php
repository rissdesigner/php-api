<?php

namespace Database\Factories;

use App\Enums\Language;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'login' => fake()->unique()->lexify('user????????????'),
            'role' => 'user',
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('test'),
            'remember_token' => Str::random(10),
            'last_login' => null,
            'light_mode' => false,
            'notes' => null,
            'language' => Language::Spanish,
            'job_title' => Str::limit(fake()->jobTitle(), 100, ''),
            'image_profile' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->role !== 'admin') {
                return;
            }

            $profile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->first();

            if ($profile) {
                $user->profiles()->syncWithoutDetaching([$profile->id]);
            }
        });
    }

    public function withoutAdminProfile(): static
    {
        return $this->afterCreating(function (User $user): void {
            $profile = Profile::query()->where('slug', Profile::ADMIN_SLUG)->first();

            if ($profile) {
                $user->profiles()->detach($profile->id);
            }
        });
    }
}
