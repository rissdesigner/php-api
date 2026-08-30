<?php

namespace Database\Seeders;

use App\Models\ContactStatus;
use Illuminate\Database\Seeder;

class ContactStatusSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->statuses() as $status) {
            ContactStatus::query()->updateOrCreate(
                ['code' => $status['code']],
                [
                    'name' => $status['name'],
                    'name_spanish' => $status['name_spanish'],
                    'order' => $status['order'],
                    'priority' => $status['priority'],
                ]
            );
        }
    }

    /**
     * @return list<array{code: string, name: string, name_spanish: string, order: int, priority: int}>
     */
    private function statuses(): array
    {
        return [
            ['code' => 'new', 'name' => 'New', 'name_spanish' => 'Nuevo', 'order' => 1, 'priority' => 10],
            ['code' => 'contacted', 'name' => 'Contacted', 'name_spanish' => 'Contactado', 'order' => 2, 'priority' => 20],
            ['code' => 'qualified', 'name' => 'Qualified', 'name_spanish' => 'Calificado', 'order' => 3, 'priority' => 30],
            ['code' => 'interested', 'name' => 'Interested', 'name_spanish' => 'Interesado', 'order' => 4, 'priority' => 40],
            ['code' => 'proposal', 'name' => 'Proposal / Quote', 'name_spanish' => 'Propuesta / Cotización', 'order' => 5, 'priority' => 50],
            ['code' => 'negotiation', 'name' => 'Negotiation', 'name_spanish' => 'Negociación', 'order' => 6, 'priority' => 60],
            ['code' => 'won', 'name' => 'Won', 'name_spanish' => 'Ganado', 'order' => 7, 'priority' => 70],
            ['code' => 'client', 'name' => 'Client', 'name_spanish' => 'Cliente', 'order' => 8, 'priority' => 80],
            ['code' => 'not_interested', 'name' => 'Not interested', 'name_spanish' => 'No interesado', 'order' => 9, 'priority' => 15],
            ['code' => 'no_response', 'name' => 'No response', 'name_spanish' => 'No responde', 'order' => 10, 'priority' => 25],
            ['code' => 'disqualified', 'name' => 'Disqualified', 'name_spanish' => 'Descalificado', 'order' => 11, 'priority' => 35],
            ['code' => 'lost', 'name' => 'Lost', 'name_spanish' => 'Perdido', 'order' => 12, 'priority' => 5],
        ];
    }
}
