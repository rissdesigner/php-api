<?php

namespace Database\Seeders;

use App\Enums\LogReaction;
use App\Models\Contact;
use App\Models\ContactLog;
use App\Models\ContactLogAttachment;
use App\Models\ContactLogReaction;
use App\Models\User;
use Illuminate\Database\Seeder;

class ContactLogSeeder extends Seeder
{
    public function run(): void
    {
        $contacts = Contact::query()->pluck('id');

        if ($contacts->isEmpty()) {
            return;
        }

        $users = User::query()->pluck('id');

        if ($users->isEmpty()) {
            return;
        }

        $rootLogs = ContactLog::factory()
            ->count(85)
            ->state(fn (): array => [
                'contact_id' => $contacts->random(),
            ])
            ->create();

        ContactLog::factory()
            ->count(15)
            ->reply($rootLogs->random())
            ->create();

        ContactLog::query()->inRandomOrder()->limit(30)->get()->each(function (ContactLog $log): void {
            if (! fake()->boolean(40)) {
                return;
            }

            ContactLogAttachment::query()->create([
                'contact_log_id' => $log->id,
                'path' => sprintf('contacts/%d/logs/%d/%s_reference.pdf', $log->contact_id, $log->id, now()->format('Y-m-d')),
                'original_name' => fake()->word().'.pdf',
            ]);
        });

        ContactLog::query()->inRandomOrder()->limit(40)->get()->each(function (ContactLog $log) use ($users): void {
            $reactors = $users->random(min($users->count(), fake()->numberBetween(1, 3)));

            foreach ($reactors as $userId) {
                ContactLogReaction::query()->create([
                    'contact_log_id' => $log->id,
                    'user_id' => $userId,
                    'reaction' => fake()->randomElement(LogReaction::cases()),
                ]);
            }
        });
    }
}
