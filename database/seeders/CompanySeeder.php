<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        $companies = Company::factory()->count(3)->create();
        $main = $companies->first();

        User::query()->each(function (User $user) use ($companies, $main): void {
            $user->update([
                'company_id' => $user->role === 'admin' ? $main->id : $companies->random()->id,
            ]);
        });
    }
}
