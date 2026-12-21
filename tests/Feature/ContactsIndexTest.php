<?php

namespace Tests\Feature;

use App\Enums\ContactMethod;
use App\Enums\Language;
use App\Models\Address;
use App\Models\Contact;
use App\Models\ContactBusiness;
use App\Models\ContactPhone;
use App\Models\Country;
use App\Models\State;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactsIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_contacts_default_to_id_descending_and_twenty_per_page(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->count(21)->create(['user_id' => $auth->id]);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/contacts');

        $ids = collect($response->json('data'))->pluck('id')->all();
        $sorted = $ids;
        rsort($sorted);

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(20, 'data');

        $this->assertSame($sorted, $ids);
    }

    public function test_contacts_can_be_sorted_by_name_ascending_and_descending(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Zulu']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Alpha']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Mike']);
        $token = $auth->createToken('api')->plainTextToken;

        $asc = $this->withToken($token)->getJson('/api/contacts?sort=name');
        $desc = $this->withToken($token)->getJson('/api/contacts?sort=-name');

        $asc->assertOk();
        $desc->assertOk();

        $this->assertSame(['Alpha', 'Mike', 'Zulu'], collect($asc->json('data'))->pluck('name')->all());
        $this->assertSame(['Zulu', 'Mike', 'Alpha'], collect($desc->json('data'))->pluck('name')->all());
    }

    public function test_contacts_reject_disallowed_sort_and_filter_columns(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/contacts?sort=password')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/contacts?sort=unknown')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/contacts?filter[password]=secret')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/customers?sort=unknown')->assertUnprocessable();
    }

    public function test_contacts_filter_name_and_email_are_partial(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create([
            'user_id' => $auth->id,
            'name' => 'Ana Lopez',
            'email' => 'ana@example.com',
        ]);
        Contact::factory()->create([
            'user_id' => $auth->id,
            'name' => 'Bob Smith',
            'email' => 'bob@example.com',
        ]);
        $token = $auth->createToken('api')->plainTextToken;

        $byName = $this->withToken($token)->getJson('/api/contacts?filter[name]=Ana');
        $byEmail = $this->withToken($token)->getJson('/api/contacts?filter[email]=bob@');

        $byName->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ana Lopez');
        $byEmail->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'bob@example.com');
    }

    public function test_contacts_filter_name_ignores_accents_and_case(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'José Pérez']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Bob Smith']);
        $token = $auth->createToken('api')->plainTextToken;

        foreach (['jose perez', 'JOSÉ', 'pérez'] as $search) {
            $this->withToken($token)->getJson('/api/contacts?filter[name]='.urlencode($search))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.name', 'José Pérez');
        }
    }

    public function test_contacts_reject_non_numeric_id_list_filters(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/contacts?filter[status_id]=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filter.status_id');
        $this->withToken($token)->getJson('/api/contacts?filter[status_id]=1, 2')->assertOk();
    }

    public function test_contacts_filter_type_is_exact(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->company()->create(['user_id' => $auth->id, 'name' => 'Acme']);
        Contact::factory()->person()->create(['user_id' => $auth->id, 'name' => 'Jane']);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/contacts?filter[type]=company');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Acme')
            ->assertJsonPath('data.0.type', 'company');
    }

    public function test_contacts_can_filter_and_sort_by_related_user(): void
    {
        $auth = User::factory()->create(['login' => 'auth', 'name' => 'Auth', 'role' => 'admin']);
        $ownerA = User::factory()->create(['login' => 'alice', 'name' => 'Alice Owner']);
        $ownerB = User::factory()->create(['login' => 'bob', 'name' => 'Bob Owner']);
        Contact::factory()->create(['user_id' => $ownerA->id, 'name' => 'Contact A']);
        Contact::factory()->create(['user_id' => $ownerB->id, 'name' => 'Contact B']);
        $token = $auth->createToken('api')->plainTextToken;

        $sorted = $this->withToken($token)->getJson('/api/contacts?sort=user_login');
        $filtered = $this->withToken($token)->getJson('/api/contacts?filter[user_name]=Alice');

        $sorted->assertOk();
        $this->assertSame(['alice', 'bob'], collect($sorted->json('data'))->pluck('user_login')->all());
        $this->assertNotNull($sorted->json('data.0.summary.addresses'));

        $filtered->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Contact A')
            ->assertJsonPath('data.0.user_name', 'Alice Owner');
    }

    public function test_contacts_combine_filter_sort_and_pagination(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Ana Z']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Ana A']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Ana M']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Bob']);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/contacts?filter[name]=Ana&sort=name&per_page=2&page=2');

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Ana Z');
    }

    public function test_customers_apply_the_same_filters_and_sort_without_including_non_clients(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Ana Client', 'client_at' => now()]);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Ana Prospect', 'client_at' => null]);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Zed Client', 'client_at' => now()]);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Bob Client', 'client_at' => now()]);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/customers?filter[name]=Client&sort=-name');

        $response->assertOk()->assertJsonCount(3, 'data');

        $this->assertSame(
            ['Zed Client', 'Bob Client', 'Ana Client'],
            collect($response->json('data'))->pluck('name')->all()
        );

        foreach ($response->json('data') as $row) {
            $this->assertNotNull($row['client_at']);
        }
    }

    public function test_contacts_filter_type_language_and_method_support_csv(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->company()->create([
            'user_id' => $auth->id,
            'name' => 'Acme',
            'language' => Language::English,
            'contact_method' => ContactMethod::Email,
        ]);
        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Jane',
            'language' => Language::Spanish,
            'contact_method' => ContactMethod::Phone,
        ]);
        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Skip',
            'language' => Language::English,
            'contact_method' => ContactMethod::Meet,
        ]);
        $token = $auth->createToken('api')->plainTextToken;

        $byType = $this->withToken($token)->getJson('/api/contacts?filter[type]=company,person');
        $byLanguage = $this->withToken($token)->getJson('/api/contacts?filter[language]=English,Spanish');
        $byMethod = $this->withToken($token)->getJson('/api/contacts?filter[contact_method]=email,phone');

        $byType->assertOk();
        $this->assertSame(['Acme', 'Jane', 'Skip'], collect($byType->json('data'))->pluck('name')->sort()->values()->all());

        $byLanguage->assertOk();
        $this->assertSame(['Acme', 'Jane', 'Skip'], collect($byLanguage->json('data'))->pluck('name')->sort()->values()->all());

        $byMethod->assertOk();
        $this->assertSame(['Acme', 'Jane'], collect($byMethod->json('data'))->pluck('name')->sort()->values()->all());
    }

    public function test_contacts_filter_business_and_status_support_csv(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $businessA = ContactBusiness::query()->where('slug', 'persona_fisica')->firstOrFail();
        $businessB = ContactBusiness::query()->where('slug', 'individual')->firstOrFail();
        $new = Status::query()->where('code', 'CN_NEW')->firstOrFail();
        $client = Status::query()->where('code', 'CN_CLIENT')->firstOrFail();
        $lost = Status::query()->where('code', 'CN_LOST')->firstOrFail();

        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Alpha',
            'country_id' => $businessA->country_id,
            'contact_business_id' => $businessA->id,
            'status_id' => $new->id,
        ]);
        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Bravo',
            'country_id' => $businessB->country_id,
            'contact_business_id' => $businessB->id,
            'status_id' => $client->id,
        ]);
        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Skip',
            'country_id' => $businessA->country_id,
            'contact_business_id' => $businessA->id,
            'status_id' => $lost->id,
        ]);
        $token = $auth->createToken('api')->plainTextToken;

        $byBusiness = $this->withToken($token)->getJson(
            '/api/contacts?filter[contact_business_id]='.$businessA->id.','.$businessB->id
        );
        $byStatus = $this->withToken($token)->getJson(
            '/api/contacts?filter[status_id]='.$new->id.','.$client->id
        );

        $byBusiness->assertOk();
        $this->assertSame(['Alpha', 'Bravo', 'Skip'], collect($byBusiness->json('data'))->pluck('name')->sort()->values()->all());

        $byStatus->assertOk();
        $this->assertSame(['Alpha', 'Bravo'], collect($byStatus->json('data'))->pluck('name')->sort()->values()->all());
    }

    public function test_contacts_filter_client_at_supports_inclusive_range(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'start', 'client_at' => '2026-08-01 00:00:00']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'end', 'client_at' => '2026-08-31 23:00:00']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'before', 'client_at' => '2026-07-31 23:59:59']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'after', 'client_at' => '2026-09-01 00:00:00']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'none', 'client_at' => null]);

        $response = $this->withToken($auth->createToken('api')->plainTextToken)
            ->getJson('/api/contacts?filter[client_at]=2026-08-01,2026-08-31');

        $response->assertOk();
        $this->assertSame(
            ['end', 'start'],
            collect($response->json('data'))->pluck('name')->sort()->values()->all()
        );
    }

    public function test_contacts_expose_and_filter_by_client_type(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'client', 'client_at' => '2026-08-01 10:00:00']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'prospect', 'client_at' => null]);
        $token = $auth->createToken('api')->plainTextToken;

        $all = $this->withToken($token)->getJson('/api/contacts');
        $clients = $this->withToken($token)->getJson('/api/contacts?filter[client_type]=client');
        $prospects = $this->withToken($token)->getJson('/api/contacts?filter[client_type]=prospect');

        $all->assertOk();
        $this->assertSame(
            ['client' => 'client', 'prospect' => 'prospect'],
            collect($all->json('data'))->pluck('client_type', 'name')->sortKeys()->all()
        );
        $clients->assertOk();
        $this->assertSame(['client'], collect($clients->json('data'))->pluck('name')->all());
        $prospects->assertOk();
        $this->assertSame(['prospect'], collect($prospects->json('data'))->pluck('name')->all());

        $asc = $this->withToken($token)->getJson('/api/contacts?sort=client_type');
        $desc = $this->withToken($token)->getJson('/api/contacts?sort=-client_type');

        $asc->assertOk();
        $this->assertSame(['client', 'prospect'], collect($asc->json('data'))->pluck('client_type')->all());
        $desc->assertOk();
        $this->assertSame(['prospect', 'client'], collect($desc->json('data'))->pluck('client_type')->all());
    }

    public function test_contacts_can_filter_and_sort_by_company_name(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $acme = Contact::factory()->company()->create(['user_id' => $auth->id, 'name' => 'Acme Inc']);
        $zeta = Contact::factory()->company()->create(['user_id' => $auth->id, 'name' => 'Zeta Corp']);
        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Alice',
            'company_contact_id' => $acme->id,
        ]);
        Contact::factory()->person()->create([
            'user_id' => $auth->id,
            'name' => 'Bob',
            'company_contact_id' => $zeta->id,
        ]);
        $token = $auth->createToken('api')->plainTextToken;

        $sorted = $this->withToken($token)->getJson('/api/contacts?sort=company_name');
        $filtered = $this->withToken($token)->getJson('/api/contacts?filter[company_name]=Acme');

        $sorted->assertOk();
        $this->assertSame(
            ['Acme Inc', 'Zeta Corp'],
            collect($sorted->json('data'))->pluck('company_name')->filter()->values()->all()
        );

        $filtered->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Alice')
            ->assertJsonPath('data.0.company_contact_id', $acme->id)
            ->assertJsonPath('data.0.company_name', 'Acme Inc');
    }

    public function test_contacts_can_filter_and_sort_by_address_name_and_phone(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $usa = Country::query()->where('slug', 'US')->firstOrFail();

        $jalisco = State::factory()->create(['name' => 'Jalisco', 'country_id' => $mexico->id]);
        $mexico->update(['name' => 'Mexico']);
        $texas = State::factory()->create(['name' => 'Texas', 'country_id' => $usa->id]);
        $usa->update(['name' => 'United States']);

        $mxContact = Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Mexico Contact']);
        $usContact = Contact::factory()->create(['user_id' => $auth->id, 'name' => 'US Contact']);

        $zapopan = Address::factory()->create([
            'country_id' => $mexico->id,
            'state_id' => $jalisco->id,
            'city' => 'Zapopan',
            'line_1' => '1 Main St',
        ]);
        $austin = Address::factory()->create([
            'country_id' => $usa->id,
            'state_id' => $texas->id,
            'city' => 'Austin',
            'line_1' => '2 Main St',
        ]);
        $mxContact->addresses()->attach($zapopan->id, ['main' => true]);
        $usContact->addresses()->attach($austin->id, ['main' => true]);

        ContactPhone::factory()->create([
            'contact_id' => $mxContact->id,
            'country_id' => $mexico->id,
            'phone' => '3345678765',
            'main' => true,
        ]);
        ContactPhone::factory()->create([
            'contact_id' => $usContact->id,
            'country_id' => $usa->id,
            'phone' => '5125550100',
            'main' => true,
        ]);
        $token = $auth->createToken('api')->plainTextToken;

        $sortedAddress = $this->withToken($token)->getJson('/api/contacts?sort=address_name');
        $filteredAddress = $this->withToken($token)->getJson('/api/contacts?filter[address_name]=Austin');
        $sortedPhone = $this->withToken($token)->getJson('/api/contacts?sort=phone');
        $filteredPhone = $this->withToken($token)->getJson('/api/contacts?filter[phone]=3345');

        $sortedAddress->assertOk();
        $this->assertSame(
            ['Mexico, Jalisco, Zapopan, 1 Main St', 'United States, Texas, Austin, 2 Main St'],
            collect($sortedAddress->json('data'))->pluck('address_name')->filter()->values()->all()
        );

        $filteredAddress->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'US Contact');

        $sortedPhone->assertOk();
        $this->assertSame(
            ['(1) 5125550100', '(52) 3345678765'],
            collect($sortedPhone->json('data'))->pluck('phone')->filter()->values()->all()
        );

        // The joins of these sorts keep the counts of the list.
        foreach ([$sortedAddress, $sortedPhone] as $sorted) {
            $summary = collect($sorted->json('data'))->firstWhere('id', $mxContact->id)['summary'];

            $this->assertSame([1, 1, 0], [$summary['addresses'], $summary['phones'], $summary['pending_events']]);
        }

        $filteredPhone->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Mexico Contact')
            ->assertJsonPath('data.0.phone', '(52) 3345678765');
    }

    public function test_contacts_filter_id_accepts_numeric_and_ref_prefix(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        $contact = Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Target']);
        Contact::factory()->create(['user_id' => $auth->id, 'name' => 'Other']);
        $token = $auth->createToken('api')->plainTextToken;

        foreach ([(string) $contact->id, 'CON-'.$contact->id, 'con-'.$contact->id] as $value) {
            $this->withToken($token)
                ->getJson('/api/contacts?filter[id]='.$value)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $contact->id)
                ->assertJsonPath('data.0.ref', 'CON-'.$contact->id)
                ->assertJsonPath('data.0.name', 'Target');
        }
    }

    public function test_contacts_allow_up_to_one_thousand_per_page(): void
    {
        $auth = User::factory()->create(['role' => 'admin']);
        Contact::factory()->count(205)->create(['user_id' => $auth->id]);
        $token = $auth->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/contacts?per_page=200')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 200)
            ->assertJsonCount(200, 'data');

        $this->withToken($token)
            ->getJson('/api/contacts?per_page=1001')
            ->assertUnprocessable();
    }
}
