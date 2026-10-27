<?php

namespace App\Enums;

use App\Models\Contact;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Model;
use LogicException;

enum SalesMetric: string
{
    case Contacts = 'contacts';
    case Events = 'events';
    case Opportunities = 'opportunities';
    case Quotes = 'quotes';
    case PaidInvoices = 'paid_invoices';

    /**
     * Every metric with its rules and defaults, as served by GET /sales-goal-metrics.
     *
     * @return list<array<string, mixed>>
     */
    public static function catalog(): array
    {
        return array_map(fn (self $metric): array => $metric->definition(), self::cases());
    }

    public static function forModel(Model $model): self
    {
        foreach (self::cases() as $metric) {
            if ($model instanceof ($metric->modelClass())) {
                return $metric;
            }
        }

        throw new LogicException('No sales metric counts '.$model::class.'.');
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $cap = $this->cap();

        return [
            'metric' => $this->value,
            'name' => $this->label(),
            'description' => $this->description(),
            'type' => $this->type()->value,
            'unit' => $this->unit(),
            'cap_percent' => $cap === null ? null : bcmul($cap, '100', 2),
            'default_target' => $this->defaultTarget(),
            'default_weight' => $this->defaultWeight(),
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Contacts => __('Prospects with opportunity'),
            self::Events => __('Events'),
            self::Opportunities => __('Opportunities'),
            self::Quotes => __('Quotes'),
            self::PaidInvoices => __('Paid invoices'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Contacts => __('Contacts owned by the seller with at least one active or completed opportunity. Each contact counts once, on the date of its first valid opportunity. Capped at 150%.'),
            self::Events => __('Seller events with an active or completed status (rescheduled or done), by creation date. Pending and cancelled events do not count. Capped at 150%.'),
            self::Opportunities => __('Seller opportunities with an active or completed status, by creation date. Prospecting and lost opportunities do not count. Capped at 150%.'),
            self::Quotes => __('Quotes from deals owned by the seller that were sent or accepted, by creation date. Drafts, rejected and expired quotes do not count. Capped at 150%.'),
            self::PaidInvoices => __('Amount in MXN (total × exchange rate) of invoices paid in the period for deals owned by the seller. Not capped. Commission is calculated on the subtotal without tax.'),
        };
    }

    /**
     * The entity the metric counts, matching the statuses catalog types.
     */
    public function type(): StatusType
    {
        return match ($this) {
            self::Contacts => StatusType::Contact,
            self::Events => StatusType::Event,
            self::Opportunities => StatusType::Opportunity,
            self::Quotes => StatusType::Quote,
            self::PaidInvoices => StatusType::Invoice,
        };
    }

    /**
     * `count` metrics add one per record; `amount_mxn` metrics add the record amount in base currency.
     */
    public function unit(): string
    {
        return $this === self::PaidInvoices ? 'amount_mxn' : 'count';
    }

    /**
     * Highest progress ratio a metric can contribute. Paid invoices are the end goal, so they are not capped.
     */
    public function cap(): ?string
    {
        return $this === self::PaidInvoices ? null : '1.5';
    }

    public function defaultTarget(): string
    {
        return number_format((float) config("sales_goals.metrics.{$this->value}.default_target", 0), 2, '.', '');
    }

    public function defaultWeight(): string
    {
        return number_format((float) config("sales_goals.metrics.{$this->value}.default_weight", 0), 2, '.', '');
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Contacts => Contact::class,
            self::Events => Event::class,
            self::Opportunities => Opportunity::class,
            self::Quotes => Quote::class,
            self::PaidInvoices => Invoice::class,
        };
    }
}
