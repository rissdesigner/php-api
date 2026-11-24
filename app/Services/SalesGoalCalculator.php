<?php

namespace App\Services;

use App\Enums\SalesMetric;
use App\Enums\StatusLifecycle;
use App\Models\Contact;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\SalesGoal;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesGoalCalculator
{
    /**
     * Subtotal before tax of an invoice in MXN, the base its commission is paid on.
     */
    public const COMMISSION_BASE_MXN = '(invoices.total - invoices.tax) * invoices.exchange_rate';

    /**
     * Live results of goals from the same period, keyed by goal id, with the pending records each
     * metric counted (for paid invoices, the number of invoices behind the amount) and the base of
     * the commission.
     *
     * @param  Collection<int, SalesGoal>  $goals
     * @return array<int, array{result: array<string, mixed>, records: array<string, int>, commission_base: string}>
     */
    public function evaluateMany(Collection $goals, Carbon $period): array
    {
        if ($goals->isEmpty()) {
            return [];
        }

        $userIds = $goals->pluck('user_id')->all();
        $counts = [];

        foreach ($this->countMetrics() as $metric) {
            $counts[$metric->value] = $this->pending($metric, $period, $userIds)
                ->selectRaw('records.owner_id, COUNT(*) AS total')
                ->groupBy('records.owner_id')
                ->get()
                ->pluck('total', 'owner_id');
        }

        $invoices = $this->pending(SalesMetric::PaidInvoices, $period, $userIds)
            ->get(['records.owner_id', 'records.amount', 'records.commission_base'])
            ->groupBy('owner_id');

        return $goals->mapWithKeys(function (SalesGoal $goal) use ($counts, $invoices): array {
            $ownCounts = array_map(fn (Collection $totals): int => (int) ($totals[$goal->user_id] ?? 0), $counts);
            $ownInvoices = $invoices->get($goal->user_id, collect());

            return [$goal->id => [
                'result' => $this->evaluate($goal, array_map('strval', $ownCounts), $ownInvoices),
                'records' => [...$ownCounts, SalesMetric::PaidInvoices->value => $ownInvoices->count()],
                'commission_base' => $this->commissionBase($ownInvoices),
            ]];
        })->all();
    }

    /**
     * Pending records of the goal owner for every metric up to the closed period, as applied by a closing.
     *
     * @return array<string, Collection<int, object>>
     */
    public function pendingItems(SalesGoal $goal, Carbon $period): array
    {
        $items = [];

        foreach (SalesMetric::cases() as $metric) {
            $items[$metric->value] = $this->pending($metric, $period, [$goal->user_id])
                ->orderBy('records.item_id')
                ->get(['records.item_id', 'records.amount', 'records.commission_base']);
        }

        return $items;
    }

    /**
     * Ids of the pending records of one seller and metric, the same ones pendingItems() returns.
     */
    public function pendingItemIds(SalesMetric $metric, Carbon $period, int $userId): Builder
    {
        return $this->pending($metric, $period, [$userId])->select('records.item_id');
    }

    /**
     * Ids of the records of one seller and metric that a closing applied. Not built on records()
     * because a record keeps counting in its closing even if its status changes afterwards.
     */
    public function appliedItemIds(SalesMetric $metric, int $paymentId, int $userId): Builder
    {
        $table = (new ($metric->modelClass()))->getTable();
        $owned = in_array($metric, [SalesMetric::Quotes, SalesMetric::PaidInvoices], true)
            ? DB::table($table)->join('sales', 'sales.id', '=', "{$table}.sale_id")->where('sales.user_id', $userId)
            : DB::table($table)->where("{$table}.user_id", $userId);

        return $owned->where("{$table}.sales_goal_payment_id", $paymentId)->select("{$table}.id");
    }

    /**
     * @param  array<string, Collection<int, object>>  $items  as returned by pendingItems()
     * @return array<string, mixed>
     */
    public function evaluateItems(SalesGoal $goal, array $items): array
    {
        $counts = collect($items)
            ->except(SalesMetric::PaidInvoices->value)
            ->map(fn (Collection $records): string => (string) $records->count())
            ->all();

        return $this->evaluate($goal, $counts, $items[SalesMetric::PaidInvoices->value]);
    }

    /**
     * @param  array<string, string>  $counts  metric => pending records, for every metric but paid invoices
     * @param  Collection<int, object>  $invoices  pending paid invoices with amount and commission_base in MXN
     * @return array<string, mixed>
     */
    public function evaluate(SalesGoal $goal, array $counts, Collection $invoices): array
    {
        $actuals = [
            ...$counts,
            SalesMetric::PaidInvoices->value => $this->amount($invoices),
        ];
        $metrics = [];
        $score = '0';

        foreach ($goal->metrics as $goalMetric) {
            $actual = $actuals[$goalMetric->metric->value] ?? '0';
            $progress = bcdiv($actual, (string) $goalMetric->target, 6);
            $cap = $goalMetric->metric->cap();
            $capped = $cap !== null && bccomp($progress, $cap, 6) > 0 ? $cap : $progress;
            $contribution = bcmul($capped, (string) $goalMetric->weight, 6);
            $score = bcadd($score, $contribution, 6);

            $metrics[] = [
                'metric' => $goalMetric->metric->value,
                'target' => (string) $goalMetric->target,
                'weight' => (string) $goalMetric->weight,
                'actual' => $actual,
                'progress' => $this->round(bcmul($progress, '100', 6)),
                'capped_progress' => $this->round(bcmul($capped, '100', 6)),
                'contribution' => $this->round($contribution),
            ];
        }

        $score = $this->round($score);
        $eligible = bccomp($score, (string) $goal->threshold_percent, 2) > 0;
        // The score can pass 100 because paid invoices have no cap, but the bonus never exceeds its base.
        $bonusScore = bccomp($score, '100', 2) > 0 ? '100' : $score;
        $bonus = $eligible ? $this->round(bcdiv(bcmul((string) $goal->bonus_amount, $bonusScore, 6), '100', 6)) : '0.00';
        $commission = $invoices->reduce(
            fn (string $sum, object $invoice): string => bcadd($sum, $this->commission($goal, $invoice->commission_base), 2),
            '0.00'
        );

        return [
            'score' => $score,
            'threshold_percent' => (string) $goal->threshold_percent,
            'eligible' => $eligible,
            'bonus_base' => (string) $goal->bonus_amount,
            'bonus_amount' => $bonus,
            'commission_percent' => (string) $goal->commission_percent,
            'commission_amount' => $commission,
            'total_amount' => bcadd($bonus, $commission, 2),
            'metrics' => $metrics,
        ];
    }

    /**
     * @param  Collection<int, object>  $records  pending records with amount in MXN
     */
    public function amount(Collection $records): string
    {
        return $records->reduce(fn (string $sum, object $record): string => bcadd($sum, $this->round($record->amount), 2), '0.00');
    }

    /**
     * @param  Collection<int, object>  $invoices  pending paid invoices with commission_base in MXN
     */
    public function commissionBase(Collection $invoices): string
    {
        return $invoices->reduce(
            fn (string $sum, object $invoice): string => bcadd($sum, $this->round($invoice->commission_base), 2),
            '0.00'
        );
    }

    public function commission(SalesGoal $goal, mixed $base): string
    {
        $base = number_format((float) $base, 6, '.', '');

        return $this->round(bcdiv(bcmul($base, (string) $goal->commission_percent, 6), '100', 6));
    }

    public function round(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }

    /**
     * Records of a metric that no closing has applied yet, dated from the owner's first goal period
     * up to the end of $period, so whatever became countable after an earlier closing is not lost.
     *
     * @param  list<int>  $userIds
     */
    private function pending(SalesMetric $metric, Carbon $period, array $userIds): Builder
    {
        return DB::query()
            ->fromSub($this->records($metric), 'records')
            ->joinSub(
                DB::table('sales_goals')->selectRaw('user_id, MIN(period) AS first_period')->groupBy('user_id'),
                'first_goals',
                'first_goals.user_id',
                '=',
                'records.owner_id'
            )
            ->whereIn('records.owner_id', $userIds)
            ->whereColumn('records.occurred_at', '>=', 'first_goals.first_period')
            ->where('records.occurred_at', '<=', $period->copy()->endOfMonth())
            ->whereNull('records.sales_goal_payment_id');
    }

    /**
     * Every record of a metric with its owner (seller), the date it counts on and the closing that applied it.
     */
    private function records(SalesMetric $metric): Builder
    {
        return match ($metric) {
            SalesMetric::Contacts => Contact::query()
                ->join('opportunities', 'opportunities.contact_id', '=', 'contacts.id')
                ->join('statuses', 'statuses.id', '=', 'opportunities.status_id')
                ->whereNull('opportunities.deleted_at')
                ->whereIn('statuses.status', $this->countableLifecycles())
                ->groupBy('contacts.id', 'contacts.user_id', 'contacts.sales_goal_payment_id')
                ->selectRaw('contacts.id AS item_id, contacts.user_id AS owner_id, MIN(opportunities.created_at) AS occurred_at')
                ->addSelect('contacts.sales_goal_payment_id')
                ->selectRaw('NULL AS amount, NULL AS commission_base')
                ->toBase(),
            SalesMetric::Events => $this->countable(Event::query(), 'events.user_id'),
            SalesMetric::Opportunities => $this->countable(Opportunity::query(), 'opportunities.user_id'),
            SalesMetric::Quotes => $this->countable(
                Quote::query()->join('sales', 'sales.id', '=', 'quotes.sale_id'),
                'sales.user_id'
            ),
            SalesMetric::PaidInvoices => Invoice::query()
                ->join('sales', 'sales.id', '=', 'invoices.sale_id')
                ->join('statuses', 'statuses.id', '=', 'invoices.status_id')
                ->where('statuses.status', StatusLifecycle::Completed->value)
                ->whereNotNull('invoices.paid_at')
                ->selectRaw('invoices.id AS item_id, sales.user_id AS owner_id, invoices.paid_at AS occurred_at')
                ->addSelect('invoices.sales_goal_payment_id')
                ->selectRaw('invoices.total * invoices.exchange_rate AS amount')
                ->selectRaw(self::COMMISSION_BASE_MXN.' AS commission_base')
                ->toBase(),
        };
    }

    /**
     * @param  EloquentBuilder<*>  $query
     */
    private function countable(EloquentBuilder $query, string $ownerColumn): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->join('statuses', 'statuses.id', '=', "{$table}.status_id")
            ->whereIn('statuses.status', $this->countableLifecycles())
            ->selectRaw("{$table}.id AS item_id, {$ownerColumn} AS owner_id, {$table}.created_at AS occurred_at")
            ->addSelect("{$table}.sales_goal_payment_id")
            ->selectRaw('NULL AS amount, NULL AS commission_base')
            ->toBase();
    }

    /**
     * @return list<string>
     */
    private function countableLifecycles(): array
    {
        return [StatusLifecycle::Active->value, StatusLifecycle::Freeze->value, StatusLifecycle::Completed->value];
    }

    /**
     * @return list<SalesMetric>
     */
    private function countMetrics(): array
    {
        return array_values(array_filter(
            SalesMetric::cases(),
            fn (SalesMetric $metric): bool => $metric !== SalesMetric::PaidInvoices
        ));
    }
}
