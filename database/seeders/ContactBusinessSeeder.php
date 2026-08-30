<?php

namespace Database\Seeders;

use App\Models\ContactBusiness;
use App\Models\Country;
use Illuminate\Database\Seeder;

class ContactBusinessSeeder extends Seeder
{
    public function run(): void
    {
        $mexico = Country::query()->where('code', 'MX')->firstOrFail();
        $usa = Country::query()->where('code', 'US')->firstOrFail();

        foreach ($this->businesses($mexico->id, $usa->id) as $business) {
            ContactBusiness::query()->updateOrCreate(
                [
                    'country_id' => $business['country_id'],
                    'code' => $business['code'],
                ],
                [
                    'name' => $business['name'],
                    'type' => $business['type'],
                ]
            );
        }
    }

    /**
     * @return list<array{country_id: int, code: string, name: string, type: string}>
     */
    private function businesses(int $mexicoId, int $usaId): array
    {
        return [
            ['country_id' => $mexicoId, 'code' => 'persona_fisica', 'name' => 'Persona física', 'type' => 'person'],
            ['country_id' => $mexicoId, 'code' => 'persona_moral', 'name' => 'Persona moral', 'type' => 'company'],
            ['country_id' => $mexicoId, 'code' => 'actividad_empresarial', 'name' => 'Persona física con actividad empresarial', 'type' => 'person'],
            ['country_id' => $usaId, 'code' => 'individual', 'name' => 'Individual', 'type' => 'person'],
            ['country_id' => $usaId, 'code' => 'sole_proprietorship', 'name' => 'Sole proprietorship', 'type' => 'person'],
            ['country_id' => $usaId, 'code' => 'c_corp', 'name' => 'C-Corp', 'type' => 'company'],
            ['country_id' => $usaId, 'code' => 's_corp', 'name' => 'S-Corp', 'type' => 'company'],
            ['country_id' => $usaId, 'code' => 'llc', 'name' => 'LLC', 'type' => 'company'],
            ['country_id' => $usaId, 'code' => 'partnership', 'name' => 'Partnership', 'type' => 'company'],
            ['country_id' => $usaId, 'code' => 'nonprofit', 'name' => 'Nonprofit', 'type' => 'company'],
        ];
    }
}
