<?php

namespace App\Services\Reports;

use App\Concerns\AppliesListFilters;
use App\Models\Contact;
use App\Models\Event;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\User;
use App\Services\Reports\Concerns\BuildsReportQueries;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What each seller generated in a period, one row per user. A record counts for the user responsible for
 * it, as in the dashboard: contacts, opportunities and events by their user_id; quotes, invoices and
 * payments by the seller of their sale, and a payment without an invoice by the owner of its contact.
 * Invoices and payments are the rows of the sales report, in MXN: sold is what its chart shows (cancelled
 * invoices left out) and collected is its collected in the period (applied payments).
 * Drafts are left out of the counts and amounts; the detail lists them.
 * Every active user is a row, even without records; admins see every user, other users only themselves.
 */
class SellersReport
{
    use AppliesListFilters, BuildsReportQueries;

    /**
     * Sort keys of GET /reports/sellers. They are also its filter keys.
     */
    public const SORTS = [
        'id', 'name', 'login', 'email', 'company_id', 'last_login', 'contacts_count', 'opportunities_count',
        'events_count', 'quotes_count', 'invoices_count', 'payments_count', 'invoiced_amount', 'paid_amount',
    ];

    /**
     * Records counted per seller, in the order of the columns. They are also the lists of the detail,
     * GET /reports/sellers/{user}/{records}.
     */
    public const RECORDS = ['contacts', 'opportunities', 'events', 'quotes', 'invoices', 'payments'];

    /**
     * Filters that mean the same as in GET /users, applied by User::scopeApplyFilters.
     */
    private const USER_FILTERS = ['id', 'name', 'login', 'email', 'company_id', 'last_login'];

    /**
     * Seller column of the records that are not rows of the sales report.
     */
    private const SELLER_COLUMNS = [
        'contacts' => 'contacts.user_id',
        'opportunities' => 'opportunities.user_id',
        'events' => 'events.user_id',
        'quotes' => 'sales.user_id',
    ];

    public function __construct(private SalesReport $sales) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function sellers(
        User $user,
        Carbon $from,
        Carbon $to,
        array $filters,
        string $sort,
        string $direction,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        // Deleted users with records in the period are rows too, so the rows add up to the cards.
        $query = User::withTrashed()
            ->fromSub($this->rows($user, $from, $to), 'users')
            ->select('users.*')
            ->withListData();

        $query->applyFilters(array_intersect_key($filters, array_flip(self::USER_FILTERS)));

        foreach ($filters as $key => $value) {
            match ($key) {
                'contacts_count', 'opportunities_count', 'events_count', 'quotes_count', 'invoices_count', 'payments_count' => $query->where("users.{$key}", (int) $value),
                'invoiced_amount', 'paid_amount' => $this->constrainAmountMatch($query, "users.{$key}", (string) $value),
                default => null,
            };
        }

        $this->sortNullsLast($query, 'users', in_array($sort, self::SORTS, true) ? $sort : 'invoiced_amount', $direction);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Cards of the report; they add up the rows without column filters. Amounts in MXN.
     *
     * @return array<string, int|string>
     */
    public function summary(User $user, Carbon $from, Carbon $to): array
    {
        $query = DB::query()
            ->fromSub($this->rows($user, $from, $to), 'sellers')
            ->selectRaw('SUM(invoiced_amount) AS invoiced_amount, SUM(paid_amount) AS paid_amount');

        foreach (self::RECORDS as $records) {
            $query->selectRaw("SUM({$records}_count) AS {$records}");
        }

        $totals = $query->first();

        return [
            'currency' => 'MXN',
            ...collect(self::RECORDS)->mapWithKeys(fn (string $records): array => [$records => (int) $totals->{$records}])->all(),
            'invoiced_amount' => $this->decimal($totals->invoiced_amount),
            'paid_amount' => $this->decimal($totals->paid_amount),
        ];
    }

    /**
     * A page of one list of the seller's row: its records of the period, drafts included, newest first.
     * Null when the user may not see that seller.
     */
    public function detail(
        User $user,
        User $seller,
        string $records,
        Carbon $from,
        Carbon $to,
        int $perPage,
        int $page,
    ): ?LengthAwarePaginator {
        if (! $user->isAdmin() && $user->id !== $seller->id) {
            return null;
        }

        $query = match ($records) {
            'invoices' => $this->sales->invoiceList($user, $from, $to)
                ->where('invoices.user_id', $seller->id)
                ->orderByDesc('invoices.invoice_date'),
            'payments' => $this->sales->paymentList($user, $from, $to)
                ->where('payments.user_id', $seller->id)
                ->orderByDesc('payments.payment_date'),
            // Selected before the lock flags: the join with sales would otherwise overwrite the quote's columns.
            'quotes' => $this->sellerRecords('quotes', $user, $seller, $from, $to)
                ->select('quotes.*')
                ->withLockFlags()
                ->with(self::QUOTE_RELATIONS),
            'contacts' => $this->sellerRecords('contacts', $user, $seller, $from, $to)->withListData(),
            'opportunities' => $this->sellerRecords('opportunities', $user, $seller, $from, $to)
                ->withLockFlags()
                ->with(self::OPPORTUNITY_RELATIONS),
            'events' => $this->sellerRecords('events', $user, $seller, $from, $to)->with(self::EVENT_RELATIONS),
        };

        return $query->orderByDesc("{$records}.id")->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Users with their totals of the period: the active ones, plus the deleted ones that have records in it,
     * drafts included, so the detail of a deleted user with only drafts can still be opened.
     */
    private function rows(User $user, Carbon $from, Carbon $to): QueryBuilder
    {
        $sellerId = $user->isAdmin() ? null : $user->id;
        $rows = DB::table('users')
            ->select('users.*')
            ->when($sellerId !== null, fn (QueryBuilder $own) => $own->where('users.id', $sellerId));

        foreach ($this->totals($user, $from, $to, $sellerId) as $records => $totals) {
            $rows->leftJoinSub($totals, "{$records}_totals", "{$records}_totals.user_id", '=', 'users.id')
                ->selectRaw("COALESCE({$records}_totals.records, 0) AS {$records}_count");
        }

        return $rows
            // 0.00 and not 0, so the amount filter (a LIKE on the text) also matches the users without records.
            ->selectRaw('COALESCE(invoices_totals.invoiced, 0.00) AS invoiced_amount')
            ->selectRaw('COALESCE(payments_totals.paid, 0.00) AS paid_amount')
            ->where(function (QueryBuilder $listed): void {
                $listed->whereNull('users.deleted_at');

                foreach (self::RECORDS as $records) {
                    $listed->orWhereNotNull("{$records}_totals.user_id");
                }
            });
    }

    /**
     * Records of the period per seller (user_id, records), in the order of RECORDS; `records` counts the
     * ones that are not drafts. The invoices also carry what was sold and the payments what was collected
     * (the applied ones), both rounded per seller.
     *
     * @return array<string, QueryBuilder>
     */
    private function totals(User $user, Carbon $from, Carbon $to, ?int $sellerId): array
    {
        $totals = [];

        foreach (self::SELLER_COLUMNS as $records => $column) {
            [$draft, $bindings] = $this->draftCondition($records);
            $totals[$records] = $this->createdIn($records, $user, $from, $to)
                ->when($sellerId !== null, fn (Builder $own) => $own->where($column, $sellerId))
                ->toBase()
                ->groupBy($column)
                ->selectRaw("{$column} AS user_id, COUNT(*) FILTER (WHERE NOT {$draft}) AS records", $bindings);
        }

        $totals['invoices'] = DB::query()
            ->fromSub($this->sales->invoiceRows($user, $from, $to), 'invoice_rows')
            ->groupBy('invoice_rows.user_id')
            ->selectRaw('invoice_rows.user_id, COUNT(*) FILTER (WHERE NOT invoice_rows.is_draft) AS records')
            ->selectRaw('ROUND(COALESCE(SUM(invoice_rows.invoiced_mxn) FILTER (WHERE NOT invoice_rows.is_cancelled AND NOT invoice_rows.is_draft), 0), 2) AS invoiced');
        $totals['payments'] = DB::query()
            ->fromSub($this->sales->paymentRows($user, $from, $to), 'payment_rows')
            ->groupBy('payment_rows.user_id')
            ->selectRaw('payment_rows.user_id, COUNT(*) FILTER (WHERE NOT payment_rows.is_draft) AS records')
            ->selectRaw('ROUND(COALESCE(SUM(payment_rows.amount_base) FILTER (WHERE payment_rows.is_applied), 0), 2) AS paid');

        return $totals;
    }

    /**
     * The seller's contacts, opportunities, events or quotes of the period, newest first.
     *
     * @return Builder<*>
     */
    private function sellerRecords(string $records, User $user, User $seller, Carbon $from, Carbon $to): Builder
    {
        return $this->createdIn($records, $user, $from, $to)
            ->where(self::SELLER_COLUMNS[$records], $seller->id)
            ->orderByDesc("{$records}.created_at");
    }

    /**
     * Contacts, opportunities, events or quotes created in the period, any status, that the user can see
     * in their own lists (visibleTo). Quotes join their sale, which holds the seller.
     *
     * @return Builder<*>
     */
    private function createdIn(string $records, User $user, Carbon $from, Carbon $to): Builder
    {
        $query = match ($records) {
            'contacts' => Contact::query(),
            'opportunities' => Opportunity::query(),
            'events' => Event::query(),
            'quotes' => Quote::query()->join(
                'sales',
                fn (JoinClause $join) => $join->on('sales.id', '=', 'quotes.sale_id')->whereNull('sales.deleted_at'),
            ),
        };

        return $query->visibleTo($user)->whereBetween("{$records}.created_at", [$from, $to]);
    }
}
