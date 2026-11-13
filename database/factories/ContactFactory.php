<?php

namespace Database\Factories;

use App\Enums\ContactMethod;
use App\Enums\Language;
use App\Models\Contact;
use App\Models\ContactBusiness;
use App\Models\Country;
use App\Models\Status;
use App\Models\User;
use App\Services\SequenceService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        $type = fake()->randomElement(['company', 'person']);
        $country = $this->catalogCountry();

        return [
            'slug' => fn (): string => app(SequenceService::class)->generateFolio('contact'),
            'name' => $type === 'company' ? fake()->company() : fake()->name(),
            'type' => $type,
            'email' => fake()->optional()->safeEmail(),
            'job_title' => $type === 'person' ? fake()->jobTitle() : null,
            'tax_id' => fake()->boolean(70) ? strtoupper(fake()->unique()->bothify('????######')) : null,
            'description' => fake()->optional()->paragraph(),
            'client_at' => fake()->optional(0.4)->dateTimeBetween('-2 years'),
            'user_id' => User::factory(),
            'company_contact_id' => null,
            'country_id' => $country->id,
            'contact_business_id' => $this->businessId($country->id, $type),
            'status_id' => Status::query()->where('code', 'CN_NEW')->value('id'),
            'score' => fake()->optional(0.5)->numberBetween(1, 5),
            'image_profile' => null,
            'notes' => null,
            'language' => Language::English,
            'contact_method' => fake()->randomElement(ContactMethod::cases()),
            'updated_by' => null,
        ];
    }

    public function company(): static
    {
        return $this->state(function (array $attributes): array {
            $countryId = $attributes['country_id'] ?? $this->catalogCountry()->id;

            return [
                'type' => 'company',
                'name' => fake()->company(),
                'job_title' => null,
                'country_id' => $countryId,
                'contact_business_id' => $this->businessId($countryId, 'company'),
            ];
        });
    }

    public function person(): static
    {
        return $this->state(function (array $attributes): array {
            $countryId = $attributes['country_id'] ?? $this->catalogCountry()->id;

            return [
                'type' => 'person',
                'name' => fake()->name(),
                'job_title' => fake()->jobTitle(),
                'country_id' => $countryId,
                'contact_business_id' => $this->businessId($countryId, 'person'),
            ];
        });
    }

    private function catalogCountry(): Country
    {
        return Country::query()->whereIn('slug', ['MX', 'US'])->inRandomOrder()->firstOrFail();
    }

    private function businessId(int $countryId, string $type): int
    {
        return ContactBusiness::query()
            ->where('country_id', $countryId)
            ->where('type', $type)
            ->inRandomOrder()
            ->value('id');
    }
}
