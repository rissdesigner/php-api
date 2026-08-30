<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->countries() as $country) {
            Country::query()->updateOrCreate(
                ['code' => $country['code']],
                [
                    'name' => $country['name'],
                    'calling_code' => $country['calling_code'],
                ]
            );
        }
    }

    /**
     * @return list<array{code: string, name: string, calling_code: string}>
     */
    private function countries(): array
    {
        return [
            ['code' => 'MX', 'name' => 'Mexico', 'calling_code' => '52'],
            ['code' => 'US', 'name' => 'United States', 'calling_code' => '1'],
        ];
    }
}
