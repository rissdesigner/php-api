<?php

namespace Database\Seeders;

use App\Enums\LogReaction;
use App\Models\User;
use App\Models\UserLog;
use App\Models\UserLogAttachment;
use App\Models\UserLogReaction;
use Illuminate\Database\Seeder;

class UserLogSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::query()->pluck('id');

        if ($users->isEmpty()) {
            return;
        }

        $rootLogs = UserLog::factory()
            ->count(42)
            ->state(fn (): array => [
                'user_id' => $users->random(),
            ])
            ->create();

        UserLog::factory()
            ->count(8)
            ->reply($rootLogs->random())
            ->create();

        UserLog::query()->inRandomOrder()->limit(15)->get()->each(function (UserLog $log): void {
            if (! fake()->boolean(40)) {
                return;
            }

            UserLogAttachment::query()->create([
                'user_log_id' => $log->id,
                'path' => sprintf('users/%d/logs/%d/%s_reference.pdf', $log->user_id, $log->id, now()->format('Y-m-d')),
                'original_name' => fake()->word().'.pdf',
            ]);
        });

        UserLog::query()->inRandomOrder()->limit(20)->get()->each(function (UserLog $log) use ($users): void {
            $reactors = $users->random(min($users->count(), fake()->numberBetween(1, 2)));

            foreach ($reactors as $userId) {
                UserLogReaction::query()->create([
                    'user_log_id' => $log->id,
                    'user_id' => $userId,
                    'reaction' => fake()->randomElement(LogReaction::cases()),
                ]);
            }
        });
    }
}
