<?php

namespace App\Services;

use App\Enums\SalesMetric;
use App\Models\SalesGoal;
use App\Models\SalesGoalPayment;
use App\Models\SalesGoalPaymentMetric;
use App\Models\SalesGoalPaymentUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesGoalService
{
    public function __construct(
        private SalesGoalCalculator $calculator,
        private SequenceService $sequences,
        private SellerRevenue $revenue,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SalesGoal
    {
        $period = $this->month($data['period']);
        $lastClosed = SalesGoalPayment::query()->max('period');

        // A closed month cannot be closed again, so a goal starting on one would never be applied.
        if ($lastClosed !== null && $period->lte(Carbon::parse($lastClosed))) {
            throw ValidationException::withMessages([
                'period' => __('The goal must start after the last closed period.'),
            ]);
        }

        $this->assertEndMonth($data, $period, null);

        return DB::transaction(function () use ($data, $actor, $period): SalesGoal {
            $goal = SalesGoal::query()->create([
                ...$this->attributes($data),
                'slug' => $this->sequences->generateFolio('sales_goal'),
                'user_id' => $data['user_id'],
                'period' => $period,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->syncMetrics($goal, $data['metrics']);

            return $goal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SalesGoal $goal, array $data, User $actor): SalesGoal
    {
        $lastClosed = SalesGoalPayment::query()
            ->whereHas('users', fn ($users) => $users->where('sales_goal_id', $goal->id))
            ->max('period');

        if ($lastClosed !== null && $this->termsChanged($goal, $data)) {
            throw ValidationException::withMessages([
                'metrics' => __('A goal already applied in a closing only accepts a new end month. Create a new goal to change its terms.'),
            ]);
        }

        $this->assertEndMonth($data, $goal->period, $lastClosed === null ? null : Carbon::parse($lastClosed));
        $this->assertNotExtendedOverClosings($goal, $data);

        return DB::transaction(function () use ($goal, $data, $actor): SalesGoal {
            $goal->update([...$this->attributes($data), 'updated_by' => $actor->id]);
            $this->syncMetrics($goal, $data['metrics']);

            return $goal;
        });
    }

    public function destroy(SalesGoal $goal): void
    {
        if ($goal->paymentUsers()->exists()) {
            throw ValidationException::withMessages([
                'period' => __('A goal already applied in a closing cannot be deleted.'),
            ]);
        }

        DB::transaction(function () use ($goal): void {
            $goal->metrics()->delete();
            $goal->delete();
        });
    }

    /**
     * Closed periods return the stored statement; open ones are calculated live. Each metric adds the
     * records it counted and their `list_filter`: the pending records like compliance(), or the ones
     * the closing applied. The invoiced and paid amounts
     * are only those of the month, like the sellers widget of the dashboard; a closing keeps the
     * ones it had when it was made.
     *
     * @return array{period: string, sellers: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function summary(Carbon $period, ?int $userId): array
    {
        $goals = SalesGoal::query()
            ->with(['metrics', 'user:id,name,login'])
            ->effectiveAt($period)
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->orderBy('user_id')
            ->get();
        $closings = $this->closings($period)
            ->whereIn('user_id', $goals->pluck('user_id'))
            ->get()
            ->keyBy('user_id');
        $live = $this->calculator->evaluateMany(
            $goals->reject(fn (SalesGoal $goal): bool => $closings->has($goal->user_id))->values(),
            $period
        );

        $from = $period->copy()->startOfMonth();
        $to = $period->copy()->endOfMonth();
        $invoiced = $this->revenue->invoicedPerSeller($from, $to, $userId);
        $paid = $this->revenue->paidPerSeller($from, $to, $userId);

        $sellers = $goals->map(function (SalesGoal $goal) use ($closings, $live, $invoiced, $paid, $period): array {
            $closing = $closings->get($goal->user_id);

            if ($closing !== null) {
                return $this->closedSeller($goal, $closing, $this->paymentListFilter($closing));
            }

            $result = $this->withRecords($live[$goal->id]['result'], $live[$goal->id]['records'], $this->listFilter($goal->user_id, $period));

            return [
                ...$this->sellerResult($goal, null, $result, $live[$goal->id]['commission_base']),
                'invoiced_amount' => $this->calculator->round($invoiced->get($goal->user_id, 0)),
                'paid_amount' => $this->calculator->round($paid->get($goal->user_id, 0)),
            ];
        });

        return [
            'period' => $period->format('Y-m'),
            'sellers' => $sellers->values()->all(),
            'totals' => $this->totals($sellers),
        ];
    }

    /**
     * Result of one seller for the period with the records counted per metric. Records a closing
     * already applied never count, even in a closed period, so the seller always sees what is still
     * pending. Null when the seller has no goal for the period.
     *
     * @return array<string, mixed>|null
     */
    public function compliance(int $userId, Carbon $period): ?array
    {
        $goal = SalesGoal::query()
            ->with(['metrics', 'user:id,name,login'])
            ->where('user_id', $userId)
            ->effectiveAt($period)
            ->first();

        if ($goal === null) {
            return null;
        }

        $items = $this->calculator->pendingItems($goal, $period);
        $result = $this->calculator->evaluateItems($goal, $items);
        $base = $this->calculator->commissionBase($items[SalesMetric::PaidInvoices->value]);
        $records = collect($items)->map(fn (Collection $rows): array => [
            'records' => $rows->count(),
            'amount' => $this->calculator->amount($rows),
        ]);

        return [
            'period' => $period->format('Y-m'),
            ...$this->sellerResult($goal, null, $result, $base),
            'detail' => $this->detail($records, $userId, $period),
        ];
    }

    /**
     * Ids of the records a metric counts in compliance(): only the ones no closing has applied.
     */
    public function countedItemIds(SalesMetric $metric, int $userId, Carbon $period): Builder
    {
        return $this->calculator->pendingItemIds($metric, $period, $userId);
    }

    /**
     * A seller of a closing shaped like a seller of summary(), whose metrics open the records the
     * closing applied to them (filter[sales_goal_payment], see FiltersBySalesGoal).
     *
     * @return array<string, mixed>
     */
    public function paymentSeller(SalesGoalPaymentUser $seller): array
    {
        return $this->closedSeller($seller->salesGoal, $seller, $this->paymentListFilter($seller));
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, int>  $records  metric => records
     * @param  array<string, string>  $listFilter
     * @return array<string, mixed>
     */
    private function withRecords(array $result, array $records, array $listFilter): array
    {
        $result['metrics'] = array_map(fn (array $metric): array => [
            ...$metric,
            'records' => $records[$metric['metric']] ?? 0,
            'list_filter' => $listFilter,
        ], $result['metrics']);

        return $result;
    }

    /**
     * A seller read from the stored closing, including the invoiced and paid amounts of that moment.
     *
     * @param  array<string, string>  $listFilter
     * @return array<string, mixed>
     */
    private function closedSeller(SalesGoal $goal, SalesGoalPaymentUser $closing, array $listFilter): array
    {
        $records = $closing->metrics
            ->mapWithKeys(fn (SalesGoalPaymentMetric $metric): array => [$metric->metric->value => $metric->records])
            ->all();

        return [
            ...$this->sellerResult(
                $goal,
                $closing,
                $this->withRecords($closing->result(), $records, $listFilter),
                $closing->commission_base
            ),
            'invoiced_amount' => $closing->invoiced_amount,
            'paid_amount' => $closing->paid_amount,
        ];
    }

    /**
     * Filter that opens the metric's listing with the records counted (see FiltersBySalesGoal).
     *
     * @return array{sales_goal: string}
     */
    private function listFilter(int $userId, Carbon $period): array
    {
        return ['sales_goal' => $userId.':'.$period->format('Y-m')];
    }

    /**
     * Filter that opens the metric's listing with the records a closing applied to the seller.
     *
     * @return array{sales_goal_payment: string}
     */
    private function paymentListFilter(SalesGoalPaymentUser $seller): array
    {
        return ['sales_goal_payment' => $seller->sales_goal_payment_id.':'.$seller->user_id];
    }

    /**
     * Statements of the sellers in the period's closing; deleted closings are left out.
     *
     * @return EloquentBuilder<SalesGoalPaymentUser>
     */
    private function closings(Carbon $period): EloquentBuilder
    {
        return SalesGoalPaymentUser::query()
            ->with(['salesGoalPayment', 'metrics'])
            ->whereHas('salesGoalPayment', fn ($payment) => $payment->whereDate('period', $period));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function sellerResult(SalesGoal $goal, ?SalesGoalPaymentUser $closing, array $result, string $commissionBase): array
    {
        return [
            'user' => ['id' => $goal->user->id, 'name' => $goal->user->name, 'login' => $goal->user->login],
            'sales_goal_id' => $goal->id,
            'sales_goal_slug' => $goal->slug,
            'sales_goal_payment_id' => $closing?->sales_goal_payment_id,
            'sales_goal_payment_slug' => $closing?->salesGoalPayment->slug,
            'state' => $closing === null ? 'open' : 'closed',
            ...$result,
            'commission_base' => $commissionBase,
            'formula' => $this->formula($result, $commissionBase),
        ];
    }

    /**
     * The calculation of the amount to pay in words, so whoever validates it can follow the numbers.
     *
     * @param  array<string, mixed>  $result
     * @return array{bonus: string, commission: string, total: string}
     */
    private function formula(array $result, string $commissionBase): array
    {
        $amount = fn (mixed $value): string => number_format((float) $value, 2);
        $values = [
            'base' => $amount($result['bonus_base']),
            'score' => $amount($result['score']),
            'threshold' => $amount($result['threshold_percent']),
            'bonus' => $amount($result['bonus_amount']),
            'commission_base' => $amount($commissionBase),
            'percent' => $amount($result['commission_percent']),
            'commission' => $amount($result['commission_amount']),
            'total' => $amount($result['total_amount']),
        ];
        $direct = $this->calculator->round(bcdiv(bcmul($commissionBase, (string) $result['commission_percent'], 6), '100', 6));

        return [
            'bonus' => $this->bonusFormula($result, $values),
            // Rounding each invoice, or an invoice edited after the closing, can move the sum a few cents from base × percent.
            'commission' => bccomp($direct, (string) $result['commission_amount'], 2) === 0
                ? __('Commission: :commission_base × :percent% = :commission (subtotal before tax of the paid invoices)', $values)
                : __('Commission: :commission_base × :percent% ≈ :commission (calculated invoice by invoice on the subtotal before tax)', $values),
            'total' => __('Total to pay: :bonus + :commission = :total', $values),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, string>  $values
     */
    private function bonusFormula(array $result, array $values): string
    {
        if (! $result['eligible']) {
            return __('Bonus: 0.00 (score :score% does not exceed the threshold :threshold%)', $values);
        }

        if (bccomp((string) $result['score'], '100', 2) <= 0) {
            return __('Bonus: :base × :score% = :bonus (threshold :threshold%)', $values);
        }

        // Closings made before the bonus was capped at 100% keep the amount they stored.
        if (bccomp((string) $result['bonus_amount'], (string) $result['bonus_base'], 2) !== 0) {
            return __('Bonus: :base × :score% = :bonus (closed before the bonus was capped at 100%)', $values);
        }

        return __('Bonus: :base × 100% = :bonus (score :score% capped at 100%; threshold :threshold%)', $values);
    }

    /**
     * Every metric, even the ones the goal does not weigh, so the seller sees all their activity.
     *
     * @param  Collection<string, array{records: int, amount: mixed}>  $records
     * @return list<array<string, mixed>>
     */
    private function detail(Collection $records, int $userId, Carbon $period): array
    {
        $listFilter = $this->listFilter($userId, $period);

        return array_map(function (SalesMetric $metric) use ($records, $listFilter): array {
            $totals = $records->get($metric->value, ['records' => 0, 'amount' => 0]);

            return [
                'metric' => $metric->value,
                'name' => $metric->label(),
                'unit' => $metric->unit(),
                'records' => $totals['records'],
                'amount' => $metric->unit() === 'amount_mxn' ? $this->calculator->round($totals['amount']) : null,
                'list_filter' => $listFilter,
            ];
        }, SalesMetric::cases());
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $sellers
     * @return array<string, mixed>
     */
    private function totals(Collection $sellers): array
    {
        $sum = fn (string $key): string => $sellers->reduce(
            fn (string $total, array $seller): string => bcadd($total, (string) $seller[$key], 2),
            '0.00'
        );

        return [
            'sellers' => $sellers->count(),
            'eligible' => $sellers->where('eligible', true)->count(),
            'average_score' => $sellers->isEmpty() ? '0.00' : bcdiv($sum('score'), (string) $sellers->count(), 2),
            'bonus_amount' => $sum('bonus_amount'),
            'commission_amount' => $sum('commission_amount'),
            'total_amount' => $sum('total_amount'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'bonus_amount' => $data['bonus_amount'],
            'threshold_percent' => $data['threshold_percent'] ?? 50,
            'commission_percent' => $data['commission_percent'] ?? 0,
            'effective_to' => empty($data['effective_to']) ? null : $this->month($data['effective_to']),
        ];
    }

    /**
     * @param  list<array{metric: string, target: mixed, weight: mixed}>  $metrics
     */
    private function syncMetrics(SalesGoal $goal, array $metrics): void
    {
        $goal->metrics()->delete();
        $goal->metrics()->createMany(array_map(fn (array $metric): array => [
            'metric' => $metric['metric'],
            'target' => $metric['target'],
            'weight' => $metric['weight'],
        ], $metrics));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertEndMonth(array $data, Carbon $start, ?Carbon $lastClosed): void
    {
        if (empty($data['effective_to'])) {
            return;
        }

        $end = $this->month($data['effective_to']);

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'effective_to' => __('The end month cannot be before the start month of the goal.'),
            ]);
        }

        if ($lastClosed !== null && $end->lt($lastClosed)) {
            throw ValidationException::withMessages([
                'effective_to' => __('The end month cannot be before the last period closed with this goal.'),
            ]);
        }
    }

    /**
     * A goal that ended before a closed month was left out of that closing, so extending it over
     * that month would show an open result that can no longer be closed.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNotExtendedOverClosings(SalesGoal $goal, array $data): void
    {
        $lastClosed = SalesGoalPayment::query()->max('period');

        if ($goal->effective_to === null || $lastClosed === null || $goal->effective_to->gte(Carbon::parse($lastClosed))) {
            return;
        }

        $end = empty($data['effective_to']) ? null : $this->month($data['effective_to']);

        if ($end === null || $end->gt($goal->effective_to)) {
            throw ValidationException::withMessages([
                'effective_to' => __('The goal cannot be extended over periods that are already closed.'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function termsChanged(SalesGoal $goal, array $data): bool
    {
        $attributes = $this->attributes($data);
        $amount = fn (mixed $value): string => number_format((float) $value, 2, '.', '');

        foreach (['bonus_amount', 'threshold_percent', 'commission_percent'] as $field) {
            if ($amount($attributes[$field]) !== $amount($goal->{$field})) {
                return true;
            }
        }

        $current = $goal->metrics
            ->mapWithKeys(fn ($metric): array => [$metric->metric->value => [$amount($metric->target), $amount($metric->weight)]])
            ->sortKeys()
            ->all();
        $requested = collect($data['metrics'])
            ->mapWithKeys(fn (array $metric): array => [$metric['metric'] => [$amount($metric['target']), $amount($metric['weight'])]])
            ->sortKeys()
            ->all();

        return $current !== $requested;
    }

    private function month(string $value): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $value);
    }
}
