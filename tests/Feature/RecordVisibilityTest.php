<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsSalesGoalRecords;
use Tests\TestCase;

class RecordVisibilityTest extends TestCase
{
    use BuildsSalesGoalRecords, RefreshDatabase;

    private User $admin;

    private User $seller;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->seller = User::factory()->create(['role' => 'user']);
        $this->other = User::factory()->create(['role' => 'user']);

        $this->grantPermission(
            $this->seller,
            'GET_CONTACTS', 'GET_CUSTOMERS', 'GET_CONTACT_ID', 'GET_OPPORTUNITIES',
            'GET_QUOTES', 'GET_INVOICES', 'GET_PAYMENTS', 'GET_EVENTS',
        );
    }

    public function test_user_only_lists_contacts_they_own_or_created(): void
    {
        $owned = Contact::factory()->create(['user_id' => $this->seller->id, 'client_at' => now()]);
        $created = Contact::factory()->create([
            'user_id' => $this->other->id,
            'created_by' => $this->seller->id,
            'client_at' => now(),
        ]);
        $foreign = Contact::factory()->create(['user_id' => $this->other->id, 'client_at' => now()]);

        foreach (['/api/contacts', '/api/customers'] as $uri) {
            $this->assertListedIds($this->seller, $uri, [$owned, $created]);
            $this->assertListedIds($this->admin, $uri, [$owned, $created, $foreign]);
        }
    }

    public function test_user_only_lists_events_they_own_or_created(): void
    {
        $owned = $this->createEvent($this->seller, 'EV_PENDING', '2026-10-01 10:00:00');
        $created = $this->createdBySeller($this->createEvent($this->other, 'EV_PENDING', '2026-10-01 10:00:00'));
        $foreign = $this->createEvent($this->other, 'EV_PENDING', '2026-10-01 10:00:00');

        $this->assertListedIds($this->seller, '/api/events', [$owned, $created]);
        $this->assertListedIds($this->admin, '/api/events', [$owned, $created, $foreign]);
    }

    public function test_user_only_lists_sale_documents_they_sell_or_created(): void
    {
        $documents = [
            '/api/opportunities' => fn (User $seller) => $this->createOpportunity($seller, 'OPP_PROSPECTING', '2026-10-01 10:00:00'),
            '/api/quotes' => fn (User $seller) => $this->createQuote($seller, 'QT_SENT', '2026-10-01 10:00:00'),
            '/api/invoices' => fn (User $seller) => $this->createInvoice($seller, 'INV_OVERDUE', null),
            '/api/payments' => fn (User $seller) => $this->createPayment($this->createSale($seller), $this->other),
        ];

        foreach ($documents as $uri => $create) {
            $owned = $create($this->seller);
            $created = $this->createdBySeller($create($this->other));
            $foreign = $create($this->other);

            $this->assertListedIds($this->seller, $uri, [$owned, $created]);
            $this->assertListedIds($this->admin, $uri, [$owned, $created, $foreign]);
        }
    }

    public function test_payments_without_a_sale_are_visible_to_their_creator(): void
    {
        $created = $this->createPayment(null, $this->seller);
        $foreign = $this->createPayment(null, $this->other);

        $this->assertListedIds($this->seller, '/api/payments', [$created]);
        $this->assertListedIds($this->admin, '/api/payments', [$created, $foreign]);
    }

    public function test_detail_of_records_from_other_users_is_not_found(): void
    {
        $ownContact = Contact::factory()->create(['user_id' => $this->seller->id]);
        $foreignContact = Contact::factory()->create(['user_id' => $this->other->id]);
        $ownQuote = $this->createdBySeller($this->createQuote($this->other, 'QT_SENT', '2026-10-01 10:00:00'));
        $foreignQuote = $this->createQuote($this->other, 'QT_SENT', '2026-10-01 10:00:00');
        $ownPayment = $this->createPayment(null, $this->seller);

        $this->api($this->seller)->getJson('/api/contact/'.$ownContact->id)->assertOk();
        $this->api($this->seller)->getJson('/api/contact/'.$foreignContact->id)->assertNotFound();
        $this->api($this->seller)->getJson('/api/quote/'.$ownQuote->id)->assertOk();
        $this->api($this->seller)->getJson('/api/quote/'.$foreignQuote->id)->assertNotFound();
        $this->api($this->seller)->getJson('/api/sale/'.$foreignQuote->sale_id)->assertNotFound();
        $this->api($this->seller)->getJson('/api/payment/'.$ownPayment->id)->assertOk();

        $this->api($this->admin)->getJson('/api/contact/'.$foreignContact->id)->assertOk();
        $this->api($this->admin)->getJson('/api/quote/'.$foreignQuote->id)->assertOk();
        $this->api($this->admin)->getJson('/api/sale/'.$foreignQuote->sale_id)->assertOk();
    }

    /**
     * @param  list<Model>  $expected
     */
    private function assertListedIds(User $user, string $uri, array $expected): void
    {
        $listed = collect($this->api($user)->getJson($uri.'?per_page=1000')->assertOk()->json('data'))->pluck('id');

        $this->assertEqualsCanonicalizing(collect($expected)->pluck('id')->all(), $listed->all(), $uri);
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $record
     * @return TModel
     */
    private function createdBySeller(Model $record): Model
    {
        $record->forceFill(['created_by' => $this->seller->id])->save();

        return $record;
    }

    private function createPayment(?Sale $sale, User $creator): Payment
    {
        return $this->insert(new Payment, [
            'slug' => $this->nextFolio('PY'),
            'sale_id' => $sale?->id,
            'contact_id' => $sale->contact_id ?? Contact::factory()->create(['user_id' => $creator->id])->id,
            'status_id' => $this->statusId('PAY_APPLIED'),
            'payment_date' => '2026-10-01',
            'amount' => 100,
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'created_by' => $creator->id,
        ]);
    }

    private function api(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
