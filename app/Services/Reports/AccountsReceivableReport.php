<?php

namespace App\Services\Reports;

use App\Concerns\AppliesListFilters;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\User;
use App\Services\Reports\Concerns\BuildsReportQueries;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Accounts receivable of a period: the invoices of the sales report (dated in the period, same visibility)
 * that are not cancelled and still have a balance at $asOf, one row per customer. Paid and overdue are both
 * measured at $asOf: the applied payments dated up to it, and the invoices due before it. Amounts are in MXN
 * with each invoice's exchange rate. Draft invoices are left out of the rows and cards; the detail lists them.
 */
class AccountsReceivableReport
{
    use AppliesListFilters, BuildsReportQueries;

    /**
     * Sort keys of GET /reports/accounts-receivable. They are also its filter keys.
     */
    public const SORTS = [
        'id', 'slug', 'name', 'score', 'type', 'job_title', 'email', 'phone', 'total', 'paid_amount', 'balance',
        'overdue_amount', 'invoices_count', 'user_id', 'invoice_date', 'due_date',
    ];

    /**
     * Filters that mean the same as in GET /contacts, applied by Contact::scopeApplyFilters.
     */
    private const CONTACT_FILTERS = ['id', 'slug', 'name', 'type', 'email', 'job_title', 'score', 'user_id', 'phone'];

    public function __construct(private SalesReport $sales) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function customers(
        User $user,
        Carbon $from,
        Carbon $to,
        Carbon $asOf,
        array $filters,
        string $sort,
        string $direction,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        $rows = DB::table('contacts')
            ->joinSub($this->totals($user, $from, $to, $asOf), 'receivable', 'receivable.contact_id', '=', 'contacts.id')
            ->select('contacts.*')
            ->addSelect(['receivable.total', 'receivable.paid_amount', 'receivable.balance', 'receivable.overdue_amount'])
            ->addSelect(['receivable.invoices_count', 'receivable.invoice_date', 'receivable.due_date']);

        // A deleted customer may still owe invoices of the period, so they stay and the totals match.
        $query = Contact::withTrashed()
            ->fromSub($rows, 'contacts')
            ->select('contacts.*')
            ->withListData();

        $query->applyFilters(array_intersect_key($filters, array_flip(self::CONTACT_FILTERS)));

        foreach ($filters as $key => $value) {
            $value = (string) $value;

            match ($key) {
                'total', 'paid_amount', 'balance', 'overdue_amount' => $this->constrainAmountMatch($query, "contacts.{$key}", $value),
                'invoices_count' => $query->where('contacts.invoices_count', (int) $value),
                'invoice_date', 'due_date' => $this->constrainDateOnlyRange($query, "contacts.{$key}", $value),
                default => null,
            };
        }

        $this->sort($query, $sort, $direction);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Cards of the report in MXN; they add up the rows without column filters.
     *
     * @return array{currency: string, balance: string, overdue_amount: string, customers: int, invoices: int}
     */
    public function summary(User $user, Carbon $from, Carbon $to, Carbon $asOf): array
    {
        $totals = DB::query()
            ->fromSub($this->totals($user, $from, $to, $asOf), 'receivable')
            ->selectRaw('COUNT(*) AS customers, SUM(invoices_count) AS invoices')
            ->selectRaw('SUM(balance) AS balance, SUM(overdue_amount) AS overdue_amount')
            ->first();

        return [
            'currency' => 'MXN',
            'balance' => $this->decimal($totals->balance),
            'overdue_amount' => $this->decimal($totals->overdue_amount),
            'customers' => (int) $totals->customers,
            'invoices' => (int) $totals->invoices,
        ];
    }

    /**
     * Pending invoices of the customer at $asOf, drafts included, oldest due first, plus every quote,
     * opportunity and event of their sales. Null when the user sees no pending invoice of the customer.
     *
     * @return array{invoices: Collection<int, Invoice>, quotes: Collection<int, Quote>, opportunities: Collection<int, Opportunity>, events: Collection<int, Event>}|null
     */
    public function detail(User $user, Contact $contact, Carbon $from, Carbon $to, Carbon $asOf): ?array
    {
        $invoices = $this->sales->invoiceList($user, $from, $to, $asOf)
            ->where('invoices.contact_id', $contact->id)
            ->tap(fn (Builder $pending) => $this->pending($pending->getQuery(), 'invoices'))
            ->orderBy('invoices.due_date')
            ->orderBy('invoices.id')
            ->get();

        if ($invoices->isEmpty()) {
            return null;
        }

        $saleIds = $invoices->pluck('sale_id')->unique()->values()->all();
        $opportunities = Opportunity::query()
            ->whereIn('sale_id', $saleIds)
            ->withLockFlags()
            ->with(self::OPPORTUNITY_RELATIONS)
            ->orderByDesc('id')
            ->get();

        return [
            'invoices' => $invoices,
            'quotes' => Quote::query()
                ->whereIn('sale_id', $saleIds)
                ->withLockFlags()
                ->with(self::QUOTE_RELATIONS)
                ->orderByDesc('id')
                ->get(),
            'opportunities' => $opportunities,
            'events' => Event::query()
                ->where(fn (Builder $events) => $events->whereIn('sale_id', $saleIds)
                    ->orWhereIn('opportunity_id', $opportunities->pluck('id')->all()))
                ->with(self::EVENT_RELATIONS)
                ->orderByDesc('start_at')
                ->orderByDesc('id')
                ->get(),
        ];
    }

    /**
     * Totals per customer of the pending invoices that are not drafts. Balance is total − paid rounded as
     * shown, so the columns add up on screen.
     */
    private function totals(User $user, Carbon $from, Carbon $to, Carbon $asOf): QueryBuilder
    {
        $pending = DB::query()->fromSub($this->sales->invoiceRows($user, $from, $to, $asOf), 'pending');
        $this->pending($pending, 'pending');
        $pending->whereRaw('NOT pending.is_draft');
        $owed = '(pending.invoiced_mxn - pending.paid_base)';

        return $pending
            ->groupBy('pending.contact_id')
            ->select('pending.contact_id')
            ->selectRaw('ROUND(SUM(pending.invoiced_mxn), 2) AS total')
            ->selectRaw('ROUND(SUM(pending.paid_base), 2) AS paid_amount')
            ->selectRaw('ROUND(SUM(pending.invoiced_mxn), 2) - ROUND(SUM(pending.paid_base), 2) AS balance')
            ->selectRaw("ROUND(COALESCE(SUM({$owed}) FILTER (WHERE pending.due_date < ?), 0), 2) AS overdue_amount", [$asOf->toDateString()])
            ->selectRaw('COUNT(*) AS invoices_count')
            ->selectRaw('MIN(pending.invoice_date) AS invoice_date, MIN(pending.due_date) AS due_date');
    }

    /**
     * Invoice rows of the sales report that are not cancelled and still owe something at $asOf.
     */
    private function pending(QueryBuilder $rows, string $table): void
    {
        $rows->whereRaw("NOT {$table}.is_cancelled")->where("{$table}.balance", '>', 0);
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function sort(Builder $query, string $sort, string $direction): void
    {
        // Same order as GET /contacts (calling code, then number), with subqueries: Contact::scopeApplySort
        // joins and selects contacts.* again, which would drop the counts of withListData().
        if ($sort === 'phone') {
            foreach (['countries.calling_code', 'contact_phones.phone'] as $column) {
                $this->orderByMainPhone($query, $column, $direction);
            }

            $query->orderByDesc('contacts.id');

            return;
        }

        $this->sortNullsLast($query, 'contacts', in_array($sort, self::SORTS, true) ? $sort : 'balance', $direction);
    }

    /**
     * @param  Builder<Contact>  $query
     */
    private function orderByMainPhone(Builder $query, string $column, string $direction): void
    {
        $value = ContactPhone::query()
            ->leftJoin('countries', 'countries.id', '=', 'contact_phones.country_id')
            ->select($column)
            ->whereColumn('contact_phones.contact_id', 'contacts.id')
            ->where('contact_phones.main', true)
            ->limit(1);
        $direction = $direction === 'asc' ? 'ASC' : 'DESC';

        $query->orderByRaw("({$value->toSql()}) {$direction} NULLS LAST", $value->getBindings());
    }
}
