<?php

namespace Tests\Feature\Concerns;

use App\Models\Contact;
use App\Models\Currency;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SalesGoal;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Inserts records straight into the database so tests control their status and dates.
 */
trait BuildsSalesGoalRecords
{
    private int $folio = 0;

    /**
     * @param  array<string, array{0: int|float, 1: int|float}>  $metrics  metric => [target, weight]
     * @param  array<string, mixed>  $extra
     */
    protected function createGoal(User $seller, string $period, array $metrics, array $extra = []): SalesGoal
    {
        $goal = SalesGoal::query()->create([
            'slug' => $this->nextFolio('SG'),
            'user_id' => $seller->id,
            'period' => $period.'-01',
            'bonus_amount' => 1000,
            'threshold_percent' => 50,
            'commission_percent' => 0,
            ...$extra,
        ]);

        foreach ($metrics as $metric => [$target, $weight]) {
            $goal->metrics()->create(['metric' => $metric, 'target' => $target, 'weight' => $weight]);
        }

        return $goal;
    }

    protected function createOpportunity(User $seller, string $status, string $createdAt, ?Contact $contact = null): Opportunity
    {
        $sale = $this->createSale($seller, $contact);

        return $this->insert(new Opportunity, [
            'slug' => $this->nextFolio('OP'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'name' => 'Deal',
            'currency_id' => $this->currencyId('MXN'),
            'amount' => 1000,
            'user_id' => $seller->id,
            'status_id' => $this->statusId($status),
            'created_at' => $createdAt,
        ]);
    }

    protected function createQuote(User $seller, string $status, string $createdAt): Quote
    {
        $sale = $this->createSale($seller);

        return $this->insert(new Quote, [
            'slug' => $this->nextFolio('QT'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'expiration_date' => '2026-12-31',
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId('MXN'),
            'exchange_rate' => 1,
            'created_at' => $createdAt,
        ]);
    }

    protected function createInvoice(
        User $seller,
        string $status,
        ?string $paidAt,
        string $total = '1160.00',
        string $tax = '160.00',
        string $currency = 'MXN',
    ): Invoice {
        $sale = $this->createSale($seller);

        return $this->insert(new Invoice, [
            'slug' => $this->nextFolio('IN'),
            'sale_id' => $sale->id,
            'contact_id' => $sale->contact_id,
            'invoice_date' => '2026-09-01',
            'due_date' => '2026-12-31',
            'paid_at' => $paidAt,
            'status_id' => $this->statusId($status),
            'currency_id' => $this->currencyId($currency),
            'exchange_rate' => Currency::query()->where('slug', $currency)->value('rate'),
            'subtotal' => bcsub($total, $tax, 2),
            'tax' => $tax,
            'total' => $total,
        ]);
    }

    protected function createEvent(User $seller, string $status, string $createdAt): Event
    {
        $contact = Contact::factory()->create(['user_id' => $seller->id]);

        return $this->insert(new Event, [
            'slug' => $this->nextFolio('EV'),
            'contact_id' => $contact->id,
            'name' => 'Call',
            'event_type_id' => EventType::query()->value('id'),
            'status_id' => $this->statusId($status),
            'start_at' => $createdAt,
            'user_id' => $seller->id,
            'created_at' => $createdAt,
        ]);
    }

    protected function statusId(string $code): int
    {
        return Status::query()->where('code', $code)->value('id');
    }

    private function createSale(User $seller, ?Contact $contact = null): Sale
    {
        $contact ??= Contact::factory()->create(['user_id' => $seller->id]);

        return Sale::query()->create([
            'slug' => $this->nextFolio('SL'),
            'contact_id' => $contact->id,
            'user_id' => $seller->id,
        ]);
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function insert(Model $model, array $attributes): Model
    {
        $model->forceFill($attributes)->save();

        return $model;
    }

    private function currencyId(string $slug): int
    {
        return Currency::query()->where('slug', $slug)->value('id');
    }

    private function nextFolio(string $prefix): string
    {
        return sprintf('%s-T-%06d', $prefix, ++$this->folio);
    }
}
