<?php

namespace Database\Seeders;

use App\Models\ContactBusiness;
use App\Models\Country;
use Illuminate\Database\Seeder;

class ContactBusinessSeeder extends Seeder
{
    public function run(): void
    {
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $usa = Country::query()->where('slug', 'US')->firstOrFail();

        foreach ($this->businesses($mexico->id, $usa->id) as $business) {
            ContactBusiness::query()->updateOrCreate(
                [
                    'country_id' => $business['country_id'],
                    'slug' => $business['slug'],
                ],
                [
                    'name' => $business['name'],
                    'type' => $business['type'],
                ]
            );
        }
    }

    /**
     * @return list<array{country_id: int, slug: string, name: string, type: string}>
     */
    private function businesses(int $mexicoId, int $usaId): array
    {
        return [
            ['country_id' => $mexicoId, 'slug' => 'persona_fisica', 'name' => 'Persona física', 'type' => 'person'],
            ['country_id' => $mexicoId, 'slug' => 'persona_moral', 'name' => 'Persona moral', 'type' => 'company'],
            ['country_id' => $mexicoId, 'slug' => 'actividad_empresarial', 'name' => 'Persona física con actividad empresarial', 'type' => 'person'],
            ['country_id' => $usaId, 'slug' => 'individual', 'name' => 'Individual', 'type' => 'person'],
            ['country_id' => $usaId, 'slug' => 'sole_proprietorship', 'name' => 'Sole proprietorship', 'type' => 'person'],
            ['country_id' => $usaId, 'slug' => 'c_corp', 'name' => 'C-Corp', 'type' => 'company'],
            ['country_id' => $usaId, 'slug' => 's_corp', 'name' => 'S-Corp', 'type' => 'company'],
            ['country_id' => $usaId, 'slug' => 'llc', 'name' => 'LLC', 'type' => 'company'],
            ['country_id' => $usaId, 'slug' => 'partnership', 'name' => 'Partnership', 'type' => 'company'],
            ['country_id' => $usaId, 'slug' => 'nonprofit', 'name' => 'Nonprofit', 'type' => 'company'],
        ];
    }
}
