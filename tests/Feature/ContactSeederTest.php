<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Country;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogs_and_contacts_are_seeded(): void
    {
        $this->seed();

        $this->assertSame(2, Country::query()->count());
        $this->assertSame(82, State::query()->count());
        $this->assertSame(200, Contact::query()->count());
        $this->assertGreaterThan(0, Contact::query()->where('type', 'company')->count());
        $this->assertGreaterThan(0, Contact::query()->where('type', 'person')->count());
        $this->assertGreaterThan(0, Contact::query()->whereNotNull('client_at')->count());
        $this->assertGreaterThan(0, Contact::query()->whereNull('client_at')->count());
        $this->assertGreaterThan(1, Contact::query()->distinct()->count('contact_status_id'));
    }

    public function test_seeded_users_and_contacts_fill_demo_fields(): void
    {
        $this->seed();

        User::query()->each(function (User $user): void {
            $this->assertNotNull($user->address_id);
            $this->assertNotNull($user->notes);
            $this->assertNotNull($user->updated_by);
            $this->assertNull($user->image_profile);
        });

        Contact::query()->each(function (Contact $contact): void {
            $this->assertNotNull($contact->notes);
            $this->assertNotNull($contact->contact_status_id);
            $this->assertNull($contact->image_profile);
            $this->assertSame(1, $contact->phones()->where('main', true)->count());
            $this->assertSame(1, $contact->mainAddress()->count());
        });
    }
}
