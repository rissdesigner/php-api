<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'login' => 'admin',
            'role' => 'admin',
            'email' => 'admin@test-mail.com',
            'password' => Hash::make('admin'),
            'email_verified_at' => now(),
            'notes' => fake()->sentence(),
            'last_login' => fake()->optional(0.5)->dateTimeBetween('-30 days'),
            'address_id' => $this->createAddress()->id,
        ]);

        $admin->update(['updated_by' => $admin->id]);

        User::factory()
            ->count(10)
            ->sequence(fn ($sequence) => [
                'login' => 'user'.($sequence->index + 1),
                'email' => 'test'.($sequence->index + 1).'@test-mail.com',
                'notes' => fake()->sentence(),
                'last_login' => fake()->optional(0.5)->dateTimeBetween('-30 days'),
                'address_id' => $this->createAddress()->id,
                'updated_by' => $admin->id,
            ])
            ->create();
    }

    private function createAddress(): Address
    {
        $state = State::query()->inRandomOrder()->firstOrFail();

        return Address::factory()->create([
            'country_id' => $state->country_id,
            'state_id' => $state->id,
        ]);
    }
}
