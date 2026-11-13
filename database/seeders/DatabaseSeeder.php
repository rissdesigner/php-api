<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CountrySeeder::class,
            StateSeeder::class,
            StatusSeeder::class,
            ContactBusinessSeeder::class,
            UserSeeder::class,
            CompanySeeder::class,
            ContactSeeder::class,
            ContactLogSeeder::class,
            UserLogSeeder::class,
            CrmDemoSeeder::class,
            CrmBulkDemoSeeder::class,
        ]);
    }
}
