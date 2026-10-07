<?php

namespace Database\Seeders;

use App\Models\EventType;
use Illuminate\Database\Seeder;

class EventTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->eventTypes() as $type) {
            EventType::query()->updateOrCreate(
                ['code' => $type['code']],
                ['name' => $type['name'], 'name_spanish' => $type['name_spanish']]
            );
        }
    }

    /**
     * @return list<array{code: string, name: string, name_spanish: string}>
     */
    private function eventTypes(): array
    {
        return [
            ['code' => 'call', 'name' => 'Call', 'name_spanish' => 'Llamada'],
            ['code' => 'message', 'name' => 'Message', 'name_spanish' => 'Mensaje'],
            ['code' => 'email', 'name' => 'Email', 'name_spanish' => 'Correo'],
            ['code' => 'meeting', 'name' => 'Meeting', 'name_spanish' => 'Reunión'],
            ['code' => 'task', 'name' => 'Task', 'name_spanish' => 'Tarea'],
            ['code' => 'other', 'name' => 'Other', 'name_spanish' => 'Otro'],
        ];
    }
}
