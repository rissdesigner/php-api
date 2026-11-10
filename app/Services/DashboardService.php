<?php

namespace App\Services;

use App\Enums\StatusType;
use App\Models\Contact;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\SalesGoal;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only aggregates of the CRM dashboard. Every method receives the inclusive period and the
 * seller to filter by (null = whole team). Amounts are in MXN with 2 decimals.
 */
class DashboardService
{
    public function __construct(
        private SalesGoalService $goals,
        private SellerRevenue $revenue,
    ) {}

    /**
     * With $comparePeriod ([from, to]) adds `previous`: the same totals calculated over that period.
     *
     * @param  array{0: Carbon, 1: Carbon}|null  $comparePeriod
     * @return array<string, mixed>
     */
    public function summary(Carbon $from, Carbon $to, ?int $userId, ?array $comparePeriod = null): array
    {
        $summary = [...$this->totals($from, $to, $userId), 'currency' => 'MXN'];

        if ($comparePeriod !== null) {
            $summary['previous'] = $this->totals($comparePeriod[0], $comparePeriod[1], $userId);
        }

        return $summary;
    }

    /**
     * Invoices with a balance as of $asOf, split in Invoice::RECEIVABLE_BUCKETS. Amounts are balance × exchange_rate.
     *
     * @return array{as_of: string, currency: string, total: array{count: int, amount: string}, overdue: array{count: int, amount: string}, buckets: list<array{key: string, count: int, amount: string}>}
     */
    public function receivables(Carbon $asOf, ?int $userId): array
    {
        $buckets = collect(array_keys(Invoice::RECEIVABLE_BUCKETS))
            ->map(fn (string $bucket): array => ['key' => $bucket, ...$this->receivable($bucket, $asOf, $userId)]);

        return [
            'as_of' => $asOf->toDateString(),
            'currency' => 'MXN',
            'total' => $this->addBuckets($buckets),
            'overdue' => $this->addBuckets($buckets->where('key', '!=', 'current')),
            'buckets' => $buckets->all(),
        ];
    }

    /**
     * Customers with overdue invoices as of $asOf, largest overdue balance first. Amounts are balance × exchange_rate.
     *
     * @return list<array{contact_id: int, name: string, invoices: int, amount: string, oldest_due_date: string}>
     */
    public function overdueCustomers(Carbon $asOf, ?int $userId, int $limit): array
    {
        $invoices = $this->ownedBy($this->joinSale(Invoice::query(), 'invoices'), 'sales.user_id', $userId)
            ->receivable('overdue', $asOf)
            ->select(['invoices.contact_id', 'invoices.due_date', DB::raw(SellerRevenue::INVOICED_MXN.' AS total_mxn')])
            ->addSelect(['paid_mxn' => Payment::appliedBaseTotalForInvoice()]);

        return DB::query()
            ->fromSub($invoices, 'overdue')
            ->join('contacts', 'contacts.id', '=', 'overdue.contact_id')
            ->groupBy('overdue.contact_id', 'contacts.name')
            ->selectRaw('overdue.contact_id, contacts.name, COUNT(*) AS invoices, SUM(total_mxn - paid_mxn) AS amount')
            ->selectRaw('MIN(overdue.due_date) AS oldest_due_date')
            ->orderByDesc('amount')
            ->orderBy('overdue.contact_id')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'contact_id' => (int) $row->contact_id,
                'name' => $row->name,
                'invoices' => (int) $row->invoices,
                'amount' => $this->decimal($row->amount),
                'oldest_due_date' => Carbon::parse($row->oldest_due_date)->toDateString(),
            ])
            ->all();
    }

    /**
     * Pending work as of $asOf. Quotes expire soon when their expiration_date is within $expiringDays, inclusive.
     *
     * @return array{as_of: string, overdue_events: int, today_events: int, expiring_quotes: int, overdue_invoices: array{count: int, amount: string}, currency: string}
     */
    public function alerts(Carbon $asOf, ?int $userId, int $expiringDays): array
    {
        $events = fn (): Builder => $this->ownedBy(Event::query(), 'events.user_id', $userId);

        return [
            'as_of' => $asOf->toDateString(),
            'overdue_events' => $events()->agenda('overdue', $asOf)->count(),
            'today_events' => $events()->agenda('today', $asOf)->count(),
            'expiring_quotes' => $this->ownedBy($this->joinSale(Quote::query(), 'quotes'), 'sales.user_id', $userId)
                ->open()
                ->whereDate('quotes.expiration_date', '>=', $asOf->toDateString())
                ->whereDate('quotes.expiration_date', '<=', $asOf->copy()->addDays($expiringDays)->toDateString())
                ->count(),
            'overdue_invoices' => $this->receivables($asOf, $userId)['overdue'],
            'currency' => 'MXN',
        ];
    }

    /**
     * Opportunities closed in the period as won or lost. The cycle is the time from created_at to closed_at of the won ones.
     *
     * @return array{won: int, lost: int, win_rate: ?string, won_amount: string, lost_amount: string, avg_won_amount: ?string, avg_cycle_days: ?string, currency: string}
     */
    public function winRate(Carbon $from, Carbon $to, ?int $userId): array
    {
        $closed = fn (string $outcome): Collection => $this->ownedBy(Opportunity::query(), 'opportunities.user_id', $userId)
            ->join('currencies', 'currencies.id', '=', 'opportunities.currency_id')
            ->whereBetween('opportunities.closed_at', [$from, $to])
            ->outcome($outcome)
            ->get([
                'opportunities.created_at',
                'opportunities.closed_at',
                DB::raw('opportunities.amount * currencies.rate AS amount_mxn'),
            ]);
        $won = $closed('won');
        $lost = $closed('lost');
        $decided = $won->count() + $lost->count();

        return [
            'won' => $won->count(),
            'lost' => $lost->count(),
            'win_rate' => $decided === 0 ? null : $this->decimal($won->count() / $decided * 100),
            'won_amount' => $this->decimal($won->sum('amount_mxn')),
            'lost_amount' => $this->decimal($lost->sum('amount_mxn')),
            'avg_won_amount' => $won->isEmpty() ? null : $this->decimal($won->avg('amount_mxn')),
            'avg_cycle_days' => $won->isEmpty() ? null : $this->decimal($won->avg(
                fn (Opportunity $opportunity): float => ($opportunity->closed_at->getTimestamp() - $opportunity->created_at->getTimestamp()) / 86400
            )),
            'currency' => 'MXN',
        ];
    }

    /**
     * @return array{contacts: int, opportunities: int, events: int, quotes: int, customers: int, invoices: int, invoiced_amount: string, paid_amount: string}
     */
    private function totals(Carbon $from, Carbon $to, ?int $userId): array
    {
        $period = [$from, $to];

        return [
            'contacts' => $this->ownedBy(Contact::query(), 'contacts.user_id', $userId)
                ->whereBetween('contacts.created_at', $period)
                ->count(),
            'opportunities' => $this->ownedBy(Opportunity::query(), 'opportunities.user_id', $userId)
                ->whereBetween('opportunities.created_at', $period)
                ->count(),
            'events' => $this->ownedBy(Event::query(), 'events.user_id', $userId)
                ->whereBetween('events.created_at', $period)
                ->count(),
            'quotes' => $this->ownedBy($this->joinSale(Quote::query(), 'quotes'), 'sales.user_id', $userId)
                ->whereBetween('quotes.created_at', $period)
                ->count(),
            'customers' => $this->ownedBy(Contact::query(), 'contacts.user_id', $userId)
                ->whereBetween('contacts.client_at', $period)
                ->count(),
            'invoices' => $this->revenue->invoices($from, $to, $userId)->count(),
            'invoiced_amount' => $this->decimal($this->revenue->invoiced($from, $to, $userId)->sum(DB::raw(SellerRevenue::INVOICED_MXN))),
            'paid_amount' => $this->decimal($this->revenue->paid($from, $to, $userId)->sum(DB::raw(SellerRevenue::PAID_MXN))),
        ];
    }

    /**
     * Opportunities created in the period, grouped by their current status.
     *
     * @return list<array<string, mixed>>
     */
    public function opportunitiesByStatus(Carbon $from, Carbon $to, ?int $userId): array
    {
        // Opportunities have no exchange rate of their own: their amount is an estimate, so the current rate is enough.
        $totals = $this->ownedBy(Opportunity::query(), 'opportunities.user_id', $userId)
            ->join('currencies', 'currencies.id', '=', 'opportunities.currency_id')
            ->whereBetween('opportunities.created_at', [$from, $to])
            ->groupBy('opportunities.status_id')
            ->selectRaw('opportunities.status_id, COUNT(*) AS records, SUM(opportunities.amount * currencies.rate) AS amount');

        return $this->byStatus(StatusType::Opportunity, $totals);
    }

    /**
     * Invoices dated in the period grouped by status, cancelled ones included.
     *
     * @return list<array<string, mixed>>
     */
    public function invoicesByStatus(Carbon $from, Carbon $to, ?int $userId): array
    {
        $totals = $this->revenue->invoices($from, $to, $userId)
            ->groupBy('invoices.status_id')
            ->selectRaw('invoices.status_id, COUNT(*) AS records, SUM('.SellerRevenue::INVOICED_MXN.') AS amount');

        return $this->byStatus(StatusType::Invoice, $totals);
    }

    /**
     * Contacts with the highest invoiced or paid amount of the period.
     *
     * @return list<array{contact_id: int, name: string, invoiced_amount: string, paid_amount: string}>
     */
    public function topCustomers(Carbon $from, Carbon $to, ?int $userId, int $limit): array
    {
        $invoiced = $this->revenue->invoiced($from, $to, $userId)
            ->groupBy('invoices.contact_id')
            ->toBase()
            ->selectRaw('invoices.contact_id, SUM('.SellerRevenue::INVOICED_MXN.') AS amount')
            ->get()
            ->pluck('amount', 'contact_id');
        $paid = $this->revenue->paid($from, $to, $userId)
            ->groupBy('payments.contact_id')
            ->toBase()
            ->selectRaw('payments.contact_id, SUM('.SellerRevenue::PAID_MXN.') AS amount')
            ->get()
            ->pluck('amount', 'contact_id');

        return Contact::query()
            ->whereIn('id', $invoiced->keys()->merge($paid->keys())->unique())
            ->pluck('name', 'id')
            ->map(fn (string $name, int $id): array => [
                'contact_id' => $id,
                'name' => $name,
                'invoiced_amount' => $this->decimal($invoiced->get($id, 0)),
                'paid_amount' => $this->decimal($paid->get($id, 0)),
            ])
            ->sortByDesc(fn (array $row): float => max((float) $row['invoiced_amount'], (float) $row['paid_amount']))
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * One row per active user that has ever been assigned a goal. The goal is the one of the
     * month of $to, calculated like GET /sales-goals/compliance; null when that month has none.
     *
     * @return list<array<string, mixed>>
     */
    public function sellers(Carbon $from, Carbon $to, ?int $userId): array
    {
        $month = $to->copy()->startOfMonth();
        $goals = collect($this->goals->summary($month, $userId)['sellers'])->keyBy('user.id');
        $invoiced = $this->revenue->invoicedPerSeller($from, $to, $userId);
        $paid = $this->revenue->paidPerSeller($from, $to, $userId);

        return User::query()
            ->whereIn('id', SalesGoal::query()->select('user_id'))
            ->when($userId !== null, fn (Builder $query) => $query->whereKey($userId))
            ->orderBy('name')
            ->get(['id', 'name', 'image_profile'])
            ->map(function (User $user) use ($goals, $invoiced, $paid, $month): array {
                $goal = $goals->get($user->id);

                return [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'image_profile' => $user->image_profile,
                    'invoiced_amount' => $this->decimal($invoiced->get($user->id, 0)),
                    'paid_amount' => $this->decimal($paid->get($user->id, 0)),
                    'goal_period' => $goal === null ? null : $month->format('Y-m'),
                    'goal_score' => $goal === null ? null : (string) $goal['score'],
                    'goal_threshold_percent' => $goal === null ? null : (string) $goal['threshold_percent'],
                ];
            })
            // Scores are never negative, so -1 sends the users without a goal to the end. The sort is
            // stable, so equal scores keep the order by name.
            ->sortByDesc(fn (array $row): float => $row['goal_score'] === null ? -1 : (float) $row['goal_score'])
            ->values()
            ->all();
    }

    /**
     * @return array{count: int, amount: string}
     */
    private function receivable(string $bucket, Carbon $asOf, ?int $userId): array
    {
        $invoices = $this->ownedBy($this->joinSale(Invoice::query(), 'invoices'), 'sales.user_id', $userId)
            ->receivable($bucket, $asOf)
            ->select(DB::raw(SellerRevenue::INVOICED_MXN.' AS total_mxn'))
            ->addSelect(['paid_mxn' => Payment::appliedBaseTotalForInvoice()]);
        $totals = DB::query()
            ->fromSub($invoices, 'receivables')
            ->selectRaw('COUNT(*) AS records, SUM(total_mxn - paid_mxn) AS amount')
            ->first();

        return ['count' => (int) $totals->records, 'amount' => $this->decimal($totals->amount ?? 0)];
    }

    /**
     * Adds the rounded amounts so the totals always match the sum of the buckets shown.
     *
     * @param  Collection<int, array{key: string, count: int, amount: string}>  $buckets
     * @return array{count: int, amount: string}
     */
    private function addBuckets(Collection $buckets): array
    {
        return [
            'count' => $buckets->sum('count'),
            'amount' => $buckets->reduce(fn (string $sum, array $bucket): string => bcadd($sum, $bucket['amount'], 2), '0.00'),
        ];
    }

    /**
     * Every status of the type in its catalog order, with the totals of $totals (status_id, records, amount).
     *
     * @return list<array<string, mixed>>
     */
    private function byStatus(StatusType $type, Builder $totals): array
    {
        $totals = $totals->toBase()->get()->keyBy('status_id');

        return Status::query()
            ->where('type', $type)
            ->orderBy('order')
            ->get()
            ->map(fn (Status $status): array => [
                'status_id' => $status->id,
                'code' => $status->code,
                'name' => $status->name,
                'name_spanish' => $status->name_spanish,
                'color' => $status->color,
                'count' => (int) ($totals->get($status->id)?->records ?? 0),
                'amount' => $this->decimal($totals->get($status->id)?->amount ?? 0),
            ])
            ->all();
    }

    /**
     * Quotes, invoices and payments belong to the seller of their sale, not to who created them.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function joinSale(Builder $query, string $table): Builder
    {
        return $query->join('sales', 'sales.id', '=', "{$table}.sale_id")->whereNull('sales.deleted_at');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function ownedBy(Builder $query, string $ownerColumn, ?int $userId): Builder
    {
        return $query->when($userId !== null, fn (Builder $owned) => $owned->where($ownerColumn, $userId));
    }

    private function decimal(mixed $amount): string
    {
        return number_format(round((float) $amount, 2), 2, '.', '');
    }
}
