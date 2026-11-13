<?php

namespace Database\Seeders;

use App\Enums\Language;
use App\Models\Address;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Country;
use App\Models\State;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class ContactSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::query()->get();
        $countries = Country::query()->get();
        $states = State::query()->get()->groupBy('country_id');
        $statusIds = Status::query()->where('type', 'contact')->pluck('id');

        $companies = $this->createContacts($users, $statusIds, 20, 'company');
        $this->createContacts($users, $statusIds, 30, 'person', $companies);

        $extraCompanies = $this->createContacts($users, $statusIds, fake()->numberBetween(50, 80), 'company');
        $this->createContacts(
            $users,
            $statusIds,
            200 - $extraCompanies->count(),
            'person',
            $companies->concat($extraCompanies)
        );

        Contact::query()->each(function (Contact $contact) use ($users, $countries, $states) {
            $this->attachPhones($contact, $users, $countries);
            $this->attachAddresses($contact, $users, $countries, $states);
        });
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  Collection<int, int>  $statusIds
     * @param  Collection<int, Contact>|null  $companies
     * @return Collection<int, Contact>
     */
    private function createContacts(
        Collection $users,
        Collection $statusIds,
        int $count,
        string $type,
        ?Collection $companies = null
    ): Collection {
        return Contact::factory()
            ->count($count)
            ->when($type === 'company', fn ($factory) => $factory->company())
            ->when($type === 'person', fn ($factory) => $factory->person())
            ->state(function () use ($users, $companies, $type, $statusIds) {
                $user = $users->random();
                $companyId = null;

                if ($type === 'person' && $companies?->isNotEmpty() && fake()->boolean(40)) {
                    $companyId = $companies->random()->id;
                }

                return [
                    'user_id' => $user->id,
                    'updated_by' => $user->id,
                    'company_contact_id' => $companyId,
                    'notes' => fake()->paragraph(),
                    'language' => fake()->randomElement(Language::cases()),
                    'status_id' => $statusIds->random(),
                    'client_at' => fake()->boolean(40) ? fake()->dateTimeBetween('-2 years') : null,
                ];
            })
            ->create();
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Country>  $countries
     */
    private function attachPhones(Contact $contact, Collection $users, Collection $countries): void
    {
        $types = collect(['personal', 'business'])->shuffle()->take(fake()->numberBetween(1, 2));

        foreach ($types as $index => $type) {
            ContactPhone::factory()->create([
                'contact_id' => $contact->id,
                'country_id' => $countries->random()->id,
                'type' => $type,
                'main' => $index === 0,
                'updated_by' => $users->random()->id,
            ]);
        }
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Country>  $countries
     * @param  Collection<int, Collection<int, State>>  $states
     */
    private function attachAddresses(Contact $contact, Collection $users, Collection $countries, Collection $states): void
    {
        $types = collect(['home', 'work', 'other'])->shuffle()->take(fake()->numberBetween(1, 2));

        foreach ($types as $index => $type) {
            $country = $countries->random();
            $state = $states->get($country->id)?->random();

            if (! $state) {
                continue;
            }

            $address = Address::factory()->create([
                'type' => $type,
                'country_id' => $country->id,
                'state_id' => $state->id,
                'updated_by' => $users->random()->id,
            ]);

            $contact->addresses()->attach($address->id, ['main' => $index === 0]);
        }
    }
}
