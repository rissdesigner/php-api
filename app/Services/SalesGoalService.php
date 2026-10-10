<?php

namespace App\Services;

use App\Enums\SalesMetric;
use App\Models\SalesGoal;
use App\Models\SalesGoalPayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesGoalService
{
    public function __construct(
        private SalesGoalCalculator $calculator,
        private SequenceService $sequences,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SalesGoal
    {
        $period = $this->month($data['period']);
        $lastClosed = SalesGoalPayment::query()->where('user_id', $data['user_id'])->max('period');

        // A new goal starting on a closed month would change which goal those statements were made with.
        if ($lastClosed !== null && $period->lte(Carbon::parse($lastClosed))) {
            throw ValidationException::withMessages([
                'period' => __('The goal must start after the last closed period of the user.'),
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
        $lastClosed = $goal->payments()->max('period');

        if ($lastClosed !== null && $this->termsChanged($goal, $data)) {
            throw ValidationException::withMessages([
                'metrics' => __('A goal already applied in a closing only accepts a new end month. Create a new goal to change its terms.'),
            ]);
        }

        $this->assertEndMonth($data, $goal->period, $lastClosed === null ? null : Carbon::parse($lastClosed));

        return DB::transaction(function () use ($goal, $data, $actor): SalesGoal {
            $goal->update([...$this->attributes($data), 'updated_by' => $actor->id]);
            $this->syncMetrics($goal, $data['metrics']);

            return $goal;
        });
    }

    public function destroy(SalesGoal $goal): void
    {
        if ($goal->payments()->exists()) {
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
     * Closed periods return the stored statement; open ones are calculated live.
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
        $closings = SalesGoalPayment::query()
            ->whereDate('period', $period)
            ->whereIn('user_id', $goals->pluck('user_id'))
            ->get()
            ->keyBy('user_id');
        $live = $this->calculator->evaluateMany(
            $goals->reject(fn (SalesGoal $goal): bool => $closings->has($goal->user_id))->values(),
            $period
        );

        $sellers = $goals->map(function (SalesGoal $goal) use ($closings, $live): array {
            $closing = $closings->get($goal->user_id);

            return $this->sellerResult($goal, $closing, $closing?->result() ?? $live[$goal->id]);
        });

        return [
            'period' => $period->format('Y-m'),
            'sellers' => $sellers->values()->all(),
            'totals' => $this->totals($sellers),
        ];
    }

    /**
     * Result of one seller for the period with the records counted per metric. Null when the
     * seller has no goal for the period.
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

        $closing = SalesGoalPayment::query()->where('user_id', $userId)->whereDate('period', $period)->first();

        if ($closing !== null) {
            $result = $closing->result();
            $records = $closing->items()
                ->toBase()
                ->selectRaw('metric, COUNT(*) AS records, SUM(amount) AS amount')
                ->groupBy('metric')
                ->get()
                ->keyBy('metric')
                ->map(fn (object $row): array => ['records' => (int) $row->records, 'amount' => $row->amount ?? 0]);
        } else {
            $items = $this->calculator->pendingItems($goal, $period);
            $result = $this->calculator->evaluateItems($goal, $items);
            $records = collect($items)->map(fn (Collection $rows): array => [
                'records' => $rows->count(),
                'amount' => $rows->reduce(fn (string $sum, object $row): string => bcadd($sum, $this->calculator->round($row->amount), 2), '0.00'),
            ]);
        }

        return [
            'period' => $period->format('Y-m'),
            ...$this->sellerResult($goal, $closing, $result),
            'detail' => $this->detail($records),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function sellerResult(SalesGoal $goal, ?SalesGoalPayment $closing, array $result): array
    {
        return [
            'user' => ['id' => $goal->user->id, 'name' => $goal->user->name, 'login' => $goal->user->login],
            'sales_goal_id' => $goal->id,
            'sales_goal_slug' => $goal->slug,
            'sales_goal_payment_id' => $closing?->id,
            'sales_goal_payment_slug' => $closing?->slug,
            'state' => $closing === null ? 'open' : 'closed',
            ...$result,
        ];
    }

    /**
     * Every metric, even the ones the goal does not weigh, so the seller sees all their activity.
     *
     * @param  Collection<string, array{records: int, amount: mixed}>  $records
     * @return list<array<string, mixed>>
     */
    private function detail(Collection $records): array
    {
        return array_map(function (SalesMetric $metric) use ($records): array {
            $totals = $records->get($metric->value, ['records' => 0, 'amount' => 0]);

            return [
                'metric' => $metric->value,
                'name' => $metric->label(),
                'unit' => $metric->unit(),
                'records' => $totals['records'],
                'amount' => $metric->unit() === 'amount_mxn' ? $this->calculator->round($totals['amount']) : null,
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
