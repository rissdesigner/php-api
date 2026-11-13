<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\Company;
use App\Models\ContactBusiness;
use App\Models\Country;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'legal_name' => $name.' S.A. de C.V.',
            'tax_id' => fake()->unique()->regexify('[A-Z]{3}[0-9]{6}[A-Z0-9]{3}'),
            'contact_business_id' => fn (): ?int => $this->mexicanBusinessId(),
            'phone' => fake()->numerify('55########'),
            'email' => fake()->unique()->companyEmail(),
            'contact_name' => fake()->name(),
            'image' => null,
            'bank_name' => fake()->randomElement(['BBVA', 'Banorte', 'Santander', 'Banamex', 'HSBC']),
            'bank_account' => fake()->numerify('##########'),
            'bank_clabe' => fake()->numerify('##################'),
            'address_id' => fn (): int => $this->mexicanAddress()->id,
            'description' => fake()->sentence(),
        ];
    }

    private function mexicanBusinessId(): ?int
    {
        return ContactBusiness::query()
            ->where('slug', 'persona_moral')
            ->whereHas('country', fn ($query) => $query->where('slug', 'MX'))
            ->value('id');
    }

    private function mexicanAddress(): Address
    {
        $countryId = Country::query()->where('slug', 'MX')->value('id');
        $state = State::query()
            ->when($countryId, fn ($query) => $query->where('country_id', $countryId))
            ->inRandomOrder()
            ->first();

        return Address::factory()->create($state ? [
            'country_id' => $state->country_id,
            'state_id' => $state->id,
        ] : []);
    }
}
