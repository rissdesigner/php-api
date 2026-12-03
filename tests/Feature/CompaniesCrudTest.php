<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Company;
use App\Models\ContactBusiness;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompaniesCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_crud_requires_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAsApi($user)
            ->getJson('/api/companies')
            ->assertForbidden();
    }

    public function test_manager_can_list_companies_and_read_form_catalogs(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'MANAGE_COMPANIES');
        Company::factory()->create(['name' => 'Acme']);

        $this->actingAsApi($user)
            ->getJson('/api/companies?filter[name]=acm')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Acme')
            ->assertJsonStructure(['data', 'meta', 'links']);

        $this->actingAsApi($user)->getJson('/api/catalogs/countries')->assertOk();
        $this->actingAsApi($user)->getJson('/api/catalogs/states')->assertOk();
        $this->actingAsApi($user)->getJson('/api/catalogs/contact-businesses')->assertOk();
    }

    public function test_company_create_show_and_catalog(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $state = State::factory()->create();
        $business = ContactBusiness::query()->where('slug', 'persona_moral')->firstOrFail();

        $created = $this->actingAsApi($actor)->postJson('/api/company', [
            ...$this->companyPayload(),
            'contact_business_id' => $business->id,
            'address' => $this->addressPayload($state),
        ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'acme')
            ->assertJsonPath('data.legal_name', 'Acme S.A. de C.V.')
            ->assertJsonPath('data.bank_clabe', '012180001234567891')
            ->assertJsonPath('data.contact_business.slug', 'persona_moral')
            ->assertJsonPath('data.address.city', 'Monterrey')
            ->assertJsonPath('data.address.state.id', $state->id);

        $id = $created->json('data.id');
        $this->assertDatabaseHas('addresses', ['id' => $created->json('data.address_id'), 'updated_by' => $actor->id]);

        $this->actingAsApi($actor)
            ->getJson("/api/company/{$id}")
            ->assertOk()
            ->assertJsonPath('data.tax_id', 'ACM010101AB1')
            ->assertJsonPath('data.address.country.id', $state->country_id);

        $this->actingAsApi($actor)
            ->getJson('/api/catalogs/companies?filter[slug]=acme')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id);
    }

    public function test_company_update_is_partial_and_can_clear_the_address(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();
        $addressId = $company->address_id;

        $this->actingAsApi($actor)
            ->putJson("/api/company/{$company->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.slug', $company->slug)
            ->assertJsonPath('data.address_id', $addressId);

        $state = State::factory()->create();

        $this->actingAsApi($actor)
            ->putJson("/api/company/{$company->id}", [
                'address' => ['id' => $addressId, ...$this->addressPayload($state)],
            ])
            ->assertOk()
            ->assertJsonPath('data.address_id', $addressId)
            ->assertJsonPath('data.address.state_id', $state->id);

        $this->actingAsApi($actor)
            ->putJson("/api/company/{$company->id}", ['address' => null])
            ->assertOk()
            ->assertJsonPath('data.address_id', null)
            ->assertJsonPath('data.address', null);
    }

    public function test_company_validation(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        Company::factory()->create(['slug' => 'acme', 'tax_id' => 'ACM010101AB1']);
        $state = State::factory()->create();
        $otherState = State::factory()->create();

        $this->actingAsApi($actor)->postJson('/api/company', [
            ...$this->companyPayload(),
            'bank_clabe' => '12345',
            'email' => 'not-an-email',
            'address' => [...$this->addressPayload($state), 'state_id' => $otherState->id],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug', 'tax_id', 'bank_clabe', 'email', 'address.state_id']);

        $this->actingAsApi($actor)->postJson('/api/company', ['slug' => 'other'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_company_image_gets_a_unique_name_and_old_files_are_kept(): void
    {
        Storage::fake('public');
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();
        $pattern = sprintf('#\Acompanies/%d/%s_[a-z0-9]{8}\.png\z#', $company->id, now()->format('Y-m-d'));

        $first = $this->actingAsApi($actor)
            ->post("/api/company/{$company->id}/image", ['image' => UploadedFile::fake()->image('logo.png')])
            ->assertOk()
            ->json('data.image');

        $second = $this->actingAsApi($actor)
            ->post("/api/company/{$company->id}/image", ['image' => UploadedFile::fake()->image('logo.png')])
            ->assertOk()
            ->json('data.image');

        $this->assertMatchesRegularExpression($pattern, $first);
        $this->assertMatchesRegularExpression($pattern, $second);
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $company->fresh()->image);

        $this->actingAsApi($actor)
            ->deleteJson("/api/company/{$company->id}/image")
            ->assertOk()
            ->assertJsonPath('data.image', null);

        Storage::disk('public')->assertExists([$first, $second]);
    }

    public function test_changing_the_company_logo_updates_saved_signatures(): void
    {
        Storage::fake('public', ['url' => config('filesystems.disks.public.url')]);
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create(['name' => 'Acme']);

        $old = $this->actingAsApi($actor)
            ->post("/api/company/{$company->id}/image", ['image' => UploadedFile::fake()->image('old.png', 786, 826)])
            ->json('data.image');
        $oldUrl = Storage::disk('public')->url($old);

        $current = User::factory()->create([
            'email_signature' => '<p>Ada</p><p><img src="'.$oldUrl.'" alt="Acme" width="95" height="100" /></p>',
        ]);
        $otherHost = User::factory()->create([
            'email_signature' => '<p>Grace</p><p><img src="http://old-host.test/storage/'.$old.'" alt="Acme" /></p>',
        ]);
        $unrelated = User::factory()->create([
            'email_signature' => '<p>Linus</p><p><img src="https://cdn.example.com/other.png" alt="Other" /></p>',
        ]);

        $new = $this->actingAsApi($actor)
            ->post("/api/company/{$company->id}/image", ['image' => UploadedFile::fake()->image('new.png', 400, 200)])
            ->assertOk()
            ->json('data.image');
        $newLogo = '<img src="'.Storage::disk('public')->url($new).'" alt="Acme" width="200" height="100" />';

        $this->assertSame('<p>Ada</p><p>'.$newLogo.'</p>', $current->fresh()->email_signature);
        $this->assertSame('<p>Grace</p><p>'.$newLogo.'</p>', $otherHost->fresh()->email_signature);
        $this->assertSame($unrelated->email_signature, $unrelated->fresh()->email_signature);
        Storage::disk('public')->assertExists($old);

        $this->actingAsApi($actor)
            ->deleteJson("/api/company/{$company->id}/image")
            ->assertOk();

        $this->assertSame('<p>Ada</p>', $current->fresh()->email_signature);
        $this->assertSame('<p>Grace</p>', $otherHost->fresh()->email_signature);
        Storage::disk('public')->assertExists([$old, $new]);
    }

    public function test_company_with_active_users_cannot_be_deleted(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();
        User::factory()->create(['company_id' => $company->id]);

        $this->actingAsApi($actor)
            ->deleteJson("/api/company/{$company->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.company.0', 'Esta empresa no se puede eliminar porque tiene usuarios asignados.');

        $this->assertNotSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_company_with_only_deleted_users_can_be_deleted(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();
        User::factory()->create(['company_id' => $company->id])->delete();

        $this->actingAsApi($actor)
            ->deleteJson("/api/company/{$company->id}")
            ->assertOk();

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_company_cannot_take_over_an_address_it_does_not_own(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();
        $otherAddress = Address::factory()->create();
        User::factory()->create(['address_id' => $otherAddress->id]);
        $state = State::factory()->create();
        $hijack = ['id' => $otherAddress->id, ...$this->addressPayload($state)];

        $this->actingAsApi($actor)
            ->putJson("/api/company/{$company->id}", ['address' => $hijack])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['address.id']);

        $this->actingAsApi($actor)
            ->postJson('/api/company', [...$this->companyPayload(), 'address' => $hijack])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['address.id']);

        $this->assertSame($otherAddress->city, $otherAddress->fresh()->city);
        $this->assertNotSame($otherAddress->id, $company->fresh()->address_id);
        $this->assertDatabaseMissing('companies', ['slug' => 'acme']);
    }

    public function test_company_catalog_is_open_to_user_permissions_and_hides_details(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->grantPermission($user, 'GET_USERS');
        $company = Company::factory()->create(['slug' => 'acme', 'name' => 'Acme']);

        $this->actingAsApi($user)
            ->getJson('/api/catalogs/companies')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', ['id' => $company->id, 'slug' => 'acme', 'name' => 'Acme']);

        $this->actingAsApi($user)
            ->getJson('/api/companies')
            ->assertForbidden();
    }

    public function test_companies_filter_phone_is_partial(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        Company::factory()->create(['name' => 'Acme', 'phone' => '8112345678']);
        Company::factory()->create(['name' => 'Zeta', 'phone' => '5598765432']);

        $this->actingAsApi($actor)
            ->getJson('/api/companies?filter[phone]=1234')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Acme');
    }

    public function test_company_without_users_is_soft_deleted(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();

        $this->actingAsApi($actor)
            ->deleteJson("/api/company/{$company->id}")
            ->assertOk();

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_user_company_can_be_set_filtered_and_cleared(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create(['name' => 'Acme']);
        $user = User::factory()->create();

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['company_id' => $company->id])
            ->assertOk()
            ->assertJsonPath('data.company_id', $company->id)
            ->assertJsonPath('data.company.name', 'Acme');

        $this->actingAsApi($actor)
            ->getJson("/api/users?filter[company_id]={$company->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.company_name', 'Acme');

        $this->actingAsApi($actor)
            ->putJson("/api/user/{$user->id}", ['company_id' => null])
            ->assertOk()
            ->assertJsonPath('data.company_id', null);
    }

    public function test_user_cannot_be_assigned_to_a_deleted_company(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $company = Company::factory()->create();
        $company->delete();

        $this->actingAsApi($actor)
            ->postJson('/api/user', [
                'name' => 'Ada Lovelace',
                'login' => 'ada',
                'role' => 'user',
                'email' => 'ada@example.com',
                'password' => 'secret12',
                'company_id' => $company->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function companyPayload(): array
    {
        return [
            'slug' => 'acme',
            'name' => 'Acme',
            'legal_name' => 'Acme S.A. de C.V.',
            'tax_id' => 'ACM010101AB1',
            'phone' => '8112345678',
            'email' => 'contacto@acme.test',
            'contact_name' => 'Ada Lovelace',
            'bank_name' => 'BBVA',
            'bank_account' => '0123456789',
            'bank_clabe' => '012180001234567891',
            'description' => 'Main company.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addressPayload(State $state): array
    {
        return [
            'type' => 'work',
            'line_1' => 'Av. Constitución 100',
            'city' => 'Monterrey',
            'zip_code' => '64000',
            'country_id' => $state->country_id,
            'state_id' => $state->id,
        ];
    }

    private function actingAsApi(User $user): self
    {
        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
