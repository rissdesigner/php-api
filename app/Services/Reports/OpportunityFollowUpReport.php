<?php

namespace App\Services\Reports;

use App\Concerns\AppliesListFilters;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Models\Currency;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Status;
use App\Models\User;
use App\Services\Reports\Concerns\BuildsReportQueries;
use App\Services\SellerRevenue;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Opportunities with activity in a period (created, or a quote, invoice, payment or event of theirs created
 * in it) and the money of their sale. Amount comes from the invoices that are neither cancelled nor drafts,
 * else from the latest accepted quote, else from the opportunity, in that document's currency.
 * Drafts are left out of the counts and totals: draft quotes, payments and events of the counts of a row,
 * and prospecting opportunities of the cards. The list and the detail still show them.
 */
class OpportunityFollowUpReport
{
    use AppliesListFilters, BuildsReportQueries;

    /**
     * Sort keys => column of the report row. They are also the filter keys.
     */
    public const SORTS = [
        'id' => 'id',
        'slug' => 'slug',
        'name' => 'name',
        'sale_slug' => 'sale_slug',
        'contact_name' => 'contact_name',
        'score' => 'score',
        'user_id' => 'user_id',
        'status_id' => 'status_id',
        'currency_id' => 'report_currency_id',
        'amount' => 'report_amount',
        'paid_amount' => 'paid_amount',
        'balance' => 'balance',
        'invoice_slug' => 'invoice_slug',
        'invoice_status_id' => 'invoice_status_id',
        'invoice_due_date' => 'invoice_due_date',
        'quotes_count' => 'quotes_count',
        'payments_count' => 'payments_count',
        'events_count' => 'events_count',
        'expected_close_date' => 'expected_close_date',
        'next_event_at' => 'next_event_at',
        'created_at' => 'created_at',
        'last_activity_at' => 'last_activity_at',
        'idle_days' => 'idle_days',
    ];

    /**
     * Filters that mean the same as in GET /opportunities, applied by Opportunity::scopeApplyFilters.
     */
    private const OPPORTUNITY_FILTERS = [
        'id', 'slug', 'name', 'sale_slug', 'contact_name', 'score', 'user_id', 'status_id', 'created_at', 'expected_close_date',
    ];

    /**
     * Records that count as activity: table => [model, its column, the opportunity column it points to].
     */
    private const RELATED = [
        'quotes' => [Quote::class, 'sale_id', 'sale_id'],
        'invoices' => [Invoice::class, 'sale_id', 'sale_id'],
        'payments' => [Payment::class, 'sale_id', 'sale_id'],
        'events' => [Event::class, 'opportunity_id', 'id'],
    ];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(
        User $user,
        Carbon $from,
        Carbon $to,
        array $filters,
        string $sort,
        string $direction,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        $query = Opportunity::query()
            ->fromSub($this->rows($user, $from, $to), 'opportunities')
            ->with(['user:id,name,login', 'status']);

        $this->applyFilters($query, $filters);
        $this->applySort($query, $sort, $direction);

        $rows = $this->withoutJit(fn () => $query->paginate($perPage, ['*'], 'page', $page));
        $this->attachLookups($rows->getCollection());

        return $rows;
    }

    /**
     * Totals of the period in MXN: documents with their own exchange rate, opportunities with the current one.
     * Draft (prospecting) opportunities are listed but left out of the totals.
     *
     * @return array{opportunities: int, amount: string, paid_amount: string, balance: string, currency: string}
     */
    public function summary(User $user, Carbon $from, Carbon $to): array
    {
        $totals = $this->withoutJit(fn () => DB::query()
            ->fromSub($this->rows($user, $from, $to), 'report')
            ->whereRaw("status_lifecycle IS DISTINCT FROM '".StatusLifecycle::Draft->value."'")
            ->selectRaw('COUNT(*) AS opportunities, SUM(amount_mxn) AS amount, SUM(paid_mxn) AS paid_amount, SUM(balance_mxn) AS balance')
            ->first());

        return [
            'opportunities' => (int) $totals->opportunities,
            'amount' => $this->decimal($totals->amount),
            'paid_amount' => $this->decimal($totals->paid_amount),
            'balance' => $this->decimal($totals->balance),
            'currency' => 'MXN',
        ];
    }

    /**
     * Every quote, payment and event of the opportunity, newest first, whatever their status.
     *
     * @return array{quotes: Collection<int, Quote>, payments: Collection<int, Payment>, events: Collection<int, Event>}
     */
    public function detail(Opportunity $opportunity): array
    {
        // Without a sale there are no documents; 0 matches no sale.
        $sale = fn (Builder $query) => $query->where($query->qualifyColumn('sale_id'), $opportunity->sale_id ?? 0);

        return [
            'quotes' => Quote::query()
                ->tap($sale)
                ->withLockFlags()
                ->with(self::QUOTE_RELATIONS)
                ->orderByDesc('id')
                ->get(),
            'payments' => Payment::query()
                ->tap($sale)
                ->with([
                    'sale:id,slug,user_id',
                    'contact:id,name',
                    'invoice' => fn ($query) => $query->withPaidAmount(),
                    'invoice.currency',
                    'status',
                    'currency',
                    'paymentMethod',
                    'createdBy:id,name,login',
                ])
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->get(),
            'events' => Event::query()
                ->where('opportunity_id', $opportunity->id)
                ->with(self::EVENT_RELATIONS)
                ->orderByDesc('start_at')
                ->orderByDesc('id')
                ->get(),
        ];
    }

    /**
     * One row per visible opportunity with activity in the period, with every report column.
     *
     * @return Builder<Opportunity>
     */
    private function rows(User $user, Carbon $from, Carbon $to): Builder
    {
        $byInvoice = 'invoice_id IS NOT NULL';
        $byQuote = 'accepted_quote_id IS NOT NULL';
        $source = fn (string $invoice, string $quote, string $opportunity): string => "CASE WHEN {$byInvoice} THEN {$invoice} WHEN {$byQuote} THEN {$quote} ELSE {$opportunity} END";
        // A lost opportunity that was never invoiced has nothing left to collect.
        $unlessLost = fn (string $amount): string => "CASE WHEN status_lifecycle = '".StatusLifecycle::Cancel->value."' THEN 0 ELSE {$amount} END";
        $invoiced = 'ROUND(invoiced_amount, 2)';
        $invoicedPaid = 'ROUND(COALESCE(invoiced_paid_amount, 0), 2)';

        return Opportunity::query()
            ->fromSub($this->base($user, $from, $to), 'opportunities')
            ->select('opportunities.*')
            ->selectRaw($source("'invoice'", "'quote'", "'opportunity'").' AS amount_source')
            ->selectRaw($source('invoice_currency_id', 'accepted_quote_currency_id', 'currency_id').' AS report_currency_id')
            ->selectRaw($source($invoiced, 'accepted_quote_total', 'amount').' AS report_amount')
            ->selectRaw($source($invoicedPaid, '0', '0').' AS paid_amount')
            ->selectRaw($source("{$invoiced} - {$invoicedPaid}", $unlessLost('accepted_quote_total'), $unlessLost('amount')).' AS balance')
            ->selectRaw($source('invoices_mxn', 'accepted_quote_mxn', 'amount * opportunity_rate').' AS amount_mxn')
            ->selectRaw($source('COALESCE(invoices_paid_mxn, 0)', '0', '0').' AS paid_mxn')
            ->selectRaw($source(
                'invoices_mxn - COALESCE(invoices_paid_mxn, 0)',
                $unlessLost('accepted_quote_mxn'),
                $unlessLost('amount * opportunity_rate')
            ).' AS balance_mxn')
            ->selectRaw('CAST(? AS date) - CAST(last_activity_at AS date) AS idle_days', [now()->toDateString()]);
    }

    /**
     * The opportunities with the raw figures of their documents; rows() derives the report columns.
     *
     * @return Builder<Opportunity>
     */
    private function base(User $user, Carbon $from, Carbon $to): Builder
    {
        $query = Opportunity::query()
            ->visibleTo($user)
            // Joined before the laterals: with this many joins PostgreSQL keeps their order, and a
            // `WHERE id IN` would only filter after computing the laterals of every opportunity.
            ->joinSub($this->activeIds($from, $to), 'active', 'active.id', '=', 'opportunities.id')
            ->leftJoin('statuses AS opportunity_status', 'opportunity_status.id', '=', 'opportunities.status_id')
            ->leftJoin('currencies AS opportunity_currency', 'opportunity_currency.id', '=', 'opportunities.currency_id')
            ->leftJoinLateral($this->latestInvoice(), 'latest_invoice')
            ->leftJoinLateral($this->invoiceTotals(), 'invoice_totals')
            ->leftJoinLateral($this->acceptedQuote(), 'accepted_quote');

        foreach (array_keys(self::RELATED) as $table) {
            $query->leftJoinLateral($this->activity($table), "{$table}_activity");
        }

        $lastActivity = collect(array_keys(self::RELATED))
            ->map(fn (string $table): string => "{$table}_activity.last_created_at")
            ->prepend('opportunities.updated_at')
            ->implode(', ');

        return $query->select('opportunities.*')->selectRaw(<<<SQL
            (SELECT sales.slug FROM sales WHERE sales.id = opportunities.sale_id) AS sale_slug,
            (SELECT contacts.name FROM contacts WHERE contacts.id = opportunities.contact_id) AS contact_name,
            opportunity_status.status AS status_lifecycle,
            opportunity_currency.rate AS opportunity_rate,
            latest_invoice.id AS invoice_id,
            latest_invoice.slug AS invoice_slug,
            latest_invoice.status_id AS invoice_status_id,
            latest_invoice.due_date AS invoice_due_date,
            latest_invoice.currency_id AS invoice_currency_id,
            invoice_totals.invoices_count,
            invoice_totals.invoiced_amount,
            invoice_totals.invoiced_paid_amount,
            invoice_totals.invoices_mxn,
            invoice_totals.invoices_paid_mxn,
            accepted_quote.id AS accepted_quote_id,
            accepted_quote.total AS accepted_quote_total,
            accepted_quote.currency_id AS accepted_quote_currency_id,
            accepted_quote.total_mxn AS accepted_quote_mxn,
            quotes_activity.records AS quotes_count,
            payments_activity.records AS payments_count,
            events_activity.records AS events_count,
            events_activity.next_event_at,
            GREATEST({$lastActivity}) AS last_activity_at
            SQL);
    }

    /**
     * Ids of the opportunities created in the period or with a record of theirs created in it. A union of
     * range scans on created_at, so the report only computes the columns of the opportunities it lists.
     */
    private function activeIds(Carbon $from, Carbon $to): QueryBuilder
    {
        $ids = Opportunity::query()
            ->select('opportunities.id')
            ->whereBetween('opportunities.created_at', [$from, $to])
            ->toBase();

        foreach (self::RELATED as $table => [$model, $column, $outer]) {
            $ids->union($model::query()
                ->join('opportunities', "opportunities.{$outer}", '=', "{$table}.{$column}")
                ->whereBetween("{$table}.created_at", [$from, $to])
                ->select('opportunities.id')
                ->toBase());
        }

        return $ids;
    }

    /**
     * Records of the outer opportunity in one of the RELATED tables, soft-deleted ones excluded.
     *
     * @return Builder<*>
     */
    private function relatedTo(string $table): Builder
    {
        [$model, $column, $outer] = self::RELATED[$table];

        return $model::query()->whereColumn("{$table}.{$column}", "opportunities.{$outer}");
    }

    /**
     * Count of the records that are not drafts and the last time one was created, drafts included: creating
     * a draft is still activity.
     *
     * @return Builder<*>
     */
    private function activity(string $table): Builder
    {
        [$draft, $bindings] = $this->draftCondition($table);
        $query = $this->relatedTo($table)
            ->selectRaw("COUNT(*) FILTER (WHERE NOT {$draft}) AS records, MAX({$table}.created_at) AS last_created_at", $bindings);

        if ($table !== 'events') {
            return $query;
        }

        // Next follow-up: the earliest event still to be done, overdue ones included.
        $open = $this->statusIds(StatusType::Event, StatusLifecycle::Draft, StatusLifecycle::Active);

        return $query->selectRaw(
            'MIN(events.start_at) FILTER (WHERE events.status_id = ANY(?::bigint[])) AS next_event_at',
            ['{'.implode(',', $open).'}']
        );
    }

    /**
     * Invoices that make the amount: neither cancelled nor drafts.
     *
     * @return Builder<Invoice>
     */
    private function liveInvoices(): Builder
    {
        return $this->relatedTo('invoices')
            ->whereNotIn('invoices.status_id', $this->statusIds(StatusType::Invoice, StatusLifecycle::Cancel, StatusLifecycle::Draft));
    }

    /**
     * @return Builder<Invoice>
     */
    private function latestInvoice(): Builder
    {
        return $this->liveInvoices()
            ->select(['invoices.id', 'invoices.slug', 'invoices.status_id', 'invoices.due_date', 'invoices.currency_id', 'invoices.exchange_rate'])
            ->orderByDesc('invoices.invoice_date')
            ->orderByDesc('invoices.id')
            ->limit(1);
    }

    /**
     * Invoices in the currency of the latest one: as they are when the currency matches, else through MXN.
     * Paid follows Invoice::paidAmount(): applied payments in MXN over the invoice's exchange rate.
     *
     * @return Builder<Invoice>
     */
    private function invoiceTotals(): Builder
    {
        $sameCurrency = 'invoices.currency_id = latest_invoice.currency_id';
        $rate = "NULLIF(CASE WHEN {$sameCurrency} THEN invoices.exchange_rate ELSE latest_invoice.exchange_rate END, 0)";

        return $this->liveInvoices()
            ->leftJoinLateral(DB::query()->selectSub(Payment::appliedBaseTotalForInvoice(), 'base'), 'paid')
            ->selectRaw('COUNT(*) AS invoices_count')
            ->selectRaw("SUM(CASE WHEN {$sameCurrency} THEN invoices.total ELSE invoices.total * invoices.exchange_rate / NULLIF(latest_invoice.exchange_rate, 0) END) AS invoiced_amount")
            ->selectRaw("SUM(paid.base / {$rate}) AS invoiced_paid_amount")
            ->selectRaw('SUM('.SellerRevenue::INVOICED_MXN.') AS invoices_mxn')
            ->selectRaw('SUM(paid.base) AS invoices_paid_mxn');
    }

    /**
     * @return Builder<Quote>
     */
    private function acceptedQuote(): Builder
    {
        return $this->relatedTo('quotes')
            ->select(['quotes.id', 'quotes.total', 'quotes.currency_id'])
            ->selectRaw('quotes.total * quotes.exchange_rate AS total_mxn')
            ->whereIn('quotes.status_id', $this->statusIds(StatusType::Quote, StatusLifecycle::Completed))
            ->orderByDesc('quotes.id')
            ->limit(1);
    }

    /**
     * Resolved before building the query: as a subquery, PostgreSQL joins `statuses` again for every row.
     * A deleted status still marks its records, as in draftCondition().
     *
     * @return list<int>
     */
    private function statusIds(StatusType $type, StatusLifecycle ...$lifecycles): array
    {
        return Status::withTrashed()->where('type', $type)->lifecycle(...$lifecycles)->pluck('id')->all();
    }

    /**
     * @param  Builder<Opportunity>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $query->applyFilters(array_intersect_key($filters, array_flip(self::OPPORTUNITY_FILTERS)));

        foreach ($filters as $key => $value) {
            $column = 'opportunities.'.(self::SORTS[$key] ?? $key);
            $value = (string) $value;

            match ($key) {
                'invoice_slug' => $query->whereLikeUnaccent($column, '%'.$this->escapeLike($value).'%'),
                'currency_id', 'invoice_status_id' => $this->constrainExactOrIn($query, $column, $value),
                'amount', 'paid_amount', 'balance' => $this->constrainAmountMatch($query, $column, $value),
                'quotes_count', 'payments_count', 'events_count', 'idle_days' => $query->where($column, (int) $value),
                'invoice_due_date' => $this->constrainDateOnlyRange($query, $column, $value),
                'next_event_at', 'last_activity_at' => $this->constrainDateRange($query, $column, $value),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Opportunity>  $query
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        $this->sortNullsLast($query, 'opportunities', self::SORTS[$sort] ?? 'last_activity_at', $direction);
    }

    /**
     * Currency of the amount and status of the invoice, plus casts for the dates the subqueries add.
     *
     * @param  Collection<int, Opportunity>  $rows
     */
    private function attachLookups(Collection $rows): void
    {
        $currencies = Currency::query()->whereIn('id', $rows->pluck('report_currency_id')->filter()->unique())->get()->keyBy('id');
        $statuses = Status::query()->whereIn('id', $rows->pluck('invoice_status_id')->filter()->unique())->get()->keyBy('id');

        $rows->each(function (Opportunity $row) use ($currencies, $statuses): void {
            $row->mergeCasts([
                'invoice_due_date' => 'date',
                'next_event_at' => 'datetime',
                'last_activity_at' => 'datetime',
            ]);
            $row->setRelation('reportCurrency', $currencies->get($row->report_currency_id));
            $row->setRelation('invoiceStatus', $statuses->get($row->invoice_status_id));
        });
    }

    /**
     * The report query has hundreds of expressions and a high estimated cost, so PostgreSQL JIT-compiles it:
     * compiling takes seconds and running it milliseconds. SET LOCAL limits the setting to this transaction.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $query
     * @return TResult
     */
    private function withoutJit(Closure $query): mixed
    {
        return DB::transaction(function () use ($query): mixed {
            DB::statement('SET LOCAL jit = off');

            return $query();
        });
    }
}
