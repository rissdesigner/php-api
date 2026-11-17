<?php

namespace Tests\Feature;

use App\Enums\Language;
use App\Models\Contact;
use App\Models\ContactBusiness;
use App\Models\ContactOrigin;
use App\Models\Country;
use App\Models\LostReason;
use App\Models\Permission;
use App\Models\State;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_country_crud_requires_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/countries')
            ->assertForbidden();
    }

    public function test_country_crud_create_filter_and_soft_delete(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => 'English']);

        $created = $this->actingAsApi($actor)->postJson('/api/country', [
            'slug' => 'CA',
            'name' => 'Canada',
            'calling_code' => '1',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'CA');

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->getJson('/api/countries?filter[slug]=CA')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/countries?filter[name]=Canada')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAsApi($actor)
            ->deleteJson("/api/country/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/countries?filter[slug]=CA')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertSoftDeleted('countries', ['id' => $id]);
    }

    public function test_country_rejects_duplicate_slug(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)->postJson('/api/country', [
            'slug' => 'MX',
            'name' => 'Duplicate',
            'calling_code' => '52',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_state_crud_with_country_filter(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/state', [
            'slug' => 'TST',
            'name' => 'Test State',
            'country_id' => $mexico->id,
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/states?filter[country_id]='.$mexico->id)
            ->assertOk()
            ->assertJsonFragment(['slug' => 'TST']);

        $this->actingAsApi($actor)
            ->deleteJson("/api/state/{$id}")
            ->assertOk();

        $this->assertSoftDeleted('states', ['id' => $id]);
    }

    public function test_tax_crud_rejects_duplicate_slug(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $permission = Permission::query()->where('slug', 'MANAGE_TAXES')->firstOrFail();
        $user = User::factory()->create(['role' => 'user']);
        $user->permissions()->attach($permission);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/tax', [
            'slug' => 'iva_16',
            'name' => 'Dup',
            'name_spanish' => 'Dup',
            'type' => 'percentage',
            'rate' => 16,
            'country_id' => $mexico->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_contact_business_paginated_index_requires_manage_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'MANAGE_CONTACT_BUSINESSES')->firstOrFail();
        $user->permissions()->attach($permission);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contact-businesses')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_contact_business_crud_soft_delete(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/contact-business', [
            'slug' => 'test_business',
            'name' => 'Test business',
            'country_id' => $mexico->id,
            'type' => 'person',
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact-business/{$id}")
            ->assertOk();

        $this->assertSoftDeleted('contact_businesses', ['id' => $id]);
        $this->assertFalse(ContactBusiness::query()->where('slug', 'test_business')->exists());
    }

    public function test_lost_reason_update_partial(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $reason = LostReason::query()->where('slug', 'price')->firstOrFail();

        $this->actingAsApi($actor)
            ->putJson("/api/lost-reason/{$reason->id}", ['name' => 'Price updated'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'price')
            ->assertJsonPath('data.name', 'Price updated');
    }

    public function test_user_with_manage_countries_can_list_countries(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $permission = Permission::query()->where('slug', 'MANAGE_COUNTRIES')->firstOrFail();
        $user->permissions()->attach($permission);

        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/countries')->assertOk();
        $this->withToken($token)->getJson('/api/catalogs/currencies')->assertOk();
    }

    public function test_state_rejects_duplicate_slug(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $existing = State::factory()->create(['country_id' => $mexico->id, 'slug' => 'DUP']);

        $this->actingAsApi($actor)->postJson('/api/state', [
            'slug' => $existing->slug,
            'name' => 'Other',
            'country_id' => $mexico->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_state_slug_is_unique_per_country(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $usa = Country::query()->where('slug', 'US')->firstOrFail();
        State::factory()->create(['country_id' => $usa->id, 'slug' => 'AL']);

        $created = $this->actingAsApi($actor)->postJson('/api/state', [
            'slug' => 'AL',
            'name' => 'Alagoas',
            'country_id' => $mexico->id,
        ])->assertCreated();

        $this->actingAsApi($actor)
            ->putJson('/api/state/'.$created->json('data.id'), ['country_id' => $usa->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);

        $this->actingAsApi($actor)
            ->putJson('/api/state/'.$created->json('data.id'), ['name' => 'Alagoas (BR)', 'slug' => 'AL'])
            ->assertOk();
    }

    public function test_contact_business_slug_is_unique_per_country(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();
        $payload = ['slug' => 'individual', 'name' => 'Individual', 'country_id' => $mexico->id, 'type' => 'person'];

        $this->actingAsApi($actor)->postJson('/api/contact-business', $payload)->assertCreated();

        $this->actingAsApi($actor)
            ->postJson('/api/contact-business', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_contact_business_in_use_keeps_its_country_and_type(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => Language::English]);
        $contact = Contact::factory()->create(['user_id' => $actor->id]);
        $business = $contact->business;
        $otherCountry = Country::query()->whereKeyNot($business->country_id)->firstOrFail();
        $otherType = $business->type === 'person' ? 'company' : 'person';

        $this->actingAsApi($actor)
            ->putJson("/api/contact-business/{$business->id}", ['type' => $otherType, 'country_id' => $otherCountry->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'country_id'])
            ->assertJsonPath('errors.type.0', 'The country and type of a business type cannot change while it has contacts.');

        $this->actingAsApi($actor)
            ->putJson("/api/contact-business/{$business->id}", [
                'name' => 'Renamed',
                'type' => $business->type,
                'country_id' => $business->country_id,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');

        $unused = ContactBusiness::query()->create([
            'slug' => 'unused_business',
            'name' => 'Unused',
            'country_id' => $business->country_id,
            'type' => 'person',
        ]);

        $this->actingAsApi($actor)
            ->putJson("/api/contact-business/{$unused->id}", ['type' => 'company'])
            ->assertOk()
            ->assertJsonPath('data.type', 'company');
    }

    public function test_tax_create_and_destroy(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/tax', [
            'slug' => 'custom_tax',
            'name' => 'Custom',
            'name_spanish' => 'Personalizado',
            'type' => 'percentage',
            'rate' => 8,
            'country_id' => $mexico->id,
        ])->assertCreated()
            ->assertJsonPath('data.type', 'percentage');

        $id = $created->json('data.id');
        $this->assertTrue(Tax::query()->where('slug', 'custom_tax')->exists());

        $this->actingAsApi($actor)->deleteJson("/api/tax/{$id}")->assertOk();
        $this->assertSoftDeleted('taxes', ['id' => $id]);
    }

    public function test_tax_rejects_invalid_type(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $this->actingAsApi($actor)->postJson('/api/tax', [
            'slug' => 'bad_type',
            'name' => 'Bad',
            'name_spanish' => 'Mal',
            'type' => 'withholding',
            'rate' => 10,
            'country_id' => $mexico->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_tax_percentage_rate_cannot_exceed_100(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => 'Spanish']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $this->actingAsApi($actor)->postJson('/api/tax', [
            'slug' => 'high_pct',
            'name' => 'High',
            'name_spanish' => 'Alto',
            'type' => 'percentage',
            'rate' => 101,
            'country_id' => $mexico->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.rate.0', 'La tasa no puede ser mayor a 100 para impuestos de tipo porcentaje.');
    }

    public function test_tax_fixed_allows_rate_above_100(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $this->actingAsApi($actor)->postJson('/api/tax', [
            'slug' => 'flat_fee',
            'name' => 'Flat fee',
            'name_spanish' => 'Cuota fija',
            'type' => 'fixed',
            'rate' => 250.5,
            'country_id' => $mexico->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'fixed')
            ->assertJsonPath('data.rate', '250.5000');
    }

    public function test_tax_without_spanish_name_falls_back_to_name_in_catalog(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $mexico = Country::query()->where('slug', 'MX')->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/tax', [
            'slug' => 'no_spanish',
            'name' => 'Withholding',
            'type' => 'percentage',
            'rate' => 10.6667,
            'country_id' => $mexico->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name_spanish', null)
            ->assertJsonPath('data.rate', '10.6667');

        $this->actingAsApi($actor)
            ->getJson('/api/tax/'.$created->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.name_spanish', null);

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/taxes?filter[slug]=no_spanish')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name_spanish', 'Withholding');
    }

    public function test_tax_update_can_clear_spanish_name(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $tax = Tax::query()->where('slug', 'iva_16')->firstOrFail();

        $this->actingAsApi($actor)
            ->putJson("/api/tax/{$tax->id}", ['name_spanish' => null])
            ->assertOk()
            ->assertJsonPath('data.name_spanish', null);

        $this->assertSame($tax->name, $tax->fresh()->localizedName(Language::Spanish));
    }

    public function test_lost_reason_without_spanish_name_uses_name_when_localized(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $created = $this->actingAsApi($actor)->postJson('/api/lost-reason', [
            'slug' => 'untranslated_reason',
            'name' => 'Untranslated reason',
        ])
            ->assertCreated()
            ->assertJsonPath('data.name_spanish', null);

        $reason = LostReason::query()->findOrFail($created->json('data.id'));

        $this->assertSame('Untranslated reason', $reason->localizedName(Language::Spanish));
    }

    public function test_contact_business_index_accepts_type_list(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)
            ->getJson('/api/contact-businesses?filter[type]=company,person')
            ->assertOk();

        $this->actingAsApi($actor)
            ->getJson('/api/contact-businesses?filter[type]=company,robot')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter.type']);
    }

    public function test_catalog_managers_with_country_field_can_read_countries_catalog(): void
    {
        foreach (['MANAGE_STATES', 'MANAGE_TAXES', 'MANAGE_CONTACT_BUSINESSES'] as $slug) {
            $user = User::factory()->create(['role' => 'user']);
            $user->permissions()->attach(Permission::query()->where('slug', $slug)->firstOrFail());

            $this->withToken($user->createToken('api')->plainTextToken)
                ->getJson('/api/catalogs/countries')
                ->assertOk();
        }
    }

    public function test_contact_origin_paginated_index_requires_manage_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/contact-origins')
            ->assertForbidden();
    }

    public function test_contact_origin_crud_create_filter_and_soft_delete(): void
    {
        $actor = User::factory()->create(['role' => 'admin', 'language' => 'English']);

        $created = $this->actingAsApi($actor)->postJson('/api/contact-origin', [
            'code' => 'partner',
            'name' => 'Partner channel',
            'name_spanish' => 'Canal socio',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'partner');

        $id = $created->json('data.id');

        $this->actingAsApi($actor)
            ->getJson('/api/contact-origins?filter[code]=partner')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/contact-origins?filter[name]=Partner')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAsApi($actor)
            ->deleteJson("/api/contact-origin/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Deleted.');

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/contact-origins?filter[code]=partner')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertSoftDeleted('contact_origins', ['id' => $id]);
        $this->assertFalse(ContactOrigin::query()->where('code', 'partner')->exists());
    }

    public function test_contact_origin_rejects_duplicate_code(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);

        $this->actingAsApi($actor)->postJson('/api/contact-origin', [
            'code' => 'web',
            'name' => 'Duplicate',
            'name_spanish' => 'Duplicado',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_contact_origin_update_partial(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $origin = ContactOrigin::query()->where('code', 'web')->firstOrFail();

        $this->actingAsApi($actor)
            ->putJson("/api/contact-origin/{$origin->id}", ['name' => 'Website'])
            ->assertOk()
            ->assertJsonPath('data.code', 'web')
            ->assertJsonPath('data.name', 'Website');
    }

    /**
     * @return $this
     */
    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
