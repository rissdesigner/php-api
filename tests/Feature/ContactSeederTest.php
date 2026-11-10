<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Country;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Quote;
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
        $this->assertSame(250, Contact::query()->count());
        $this->assertGreaterThan(0, Contact::query()->where('type', 'company')->count());
        $this->assertGreaterThan(0, Contact::query()->where('type', 'person')->count());
        $this->assertGreaterThan(0, Contact::query()->whereNotNull('client_at')->count());
        $this->assertGreaterThan(0, Contact::query()->whereNull('client_at')->count());
        $this->assertGreaterThan(1, Contact::query()->distinct()->count('status_id'));

        // CrmDemoSeeder scenarios plus CrmBulkDemoSeeder volume.
        $this->assertSame(12 + 60, Opportunity::query()->count());
        $this->assertSame(11 + 50, Quote::query()->count());
        $this->assertSame(5 + 40, Invoice::query()->count());
        $this->assertSame(3 + 30, Payment::query()->count());
        $this->assertSame(40, Event::query()->count());
        $this->assertSame(3 + 30, Invoice::query()->whereHas('status', fn ($status) => $status->where('code', 'INV_PAID'))->count());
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
            $this->assertNotNull($contact->status_id);
            $this->assertNull($contact->image_profile);
            $this->assertSame(1, $contact->phones()->where('main', true)->count());
            $this->assertSame(1, $contact->mainAddress()->count());
        });
    }
}
