<?php

namespace App\Services;

use App\Enums\SalesMetric;
use App\Models\SalesGoal;
use App\Models\SalesGoalPayment;
use App\Models\SalesGoalPaymentUser;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesGoalClosingService
{
    public function __construct(
        private SalesGoalCalculator $calculator,
        private SequenceService $sequences,
        private SellerRevenue $revenue,
    ) {}

    /**
     * Freezes the result of every seller with a goal in the period and applies all their pending
     * records, even when a seller is not eligible, so each closing starts clean and nothing is paid twice.
     */
    public function close(Carbon $period, User $actor): SalesGoalPayment
    {
        return DB::transaction(function () use ($period, $actor): SalesGoalPayment {
            // The folio locks its sequence row until the commit, so concurrent closings wait here and
            // validate after the previous one is saved: none can close a period twice or reapply records.
            $slug = $this->sequences->generateFolio('sales_goal_payment');
            $goals = $this->closableGoals($period);

            $payment = SalesGoalPayment::query()->create([
                'slug' => $slug,
                'period' => $period,
                'users_count' => $goals->count(),
                'bonus_amount' => 0,
                'commission_amount' => 0,
                'total_amount' => 0,
                'created_by' => $actor->id,
            ]);

            $from = $period->copy()->startOfMonth();
            $to = $period->copy()->endOfMonth();
            $invoiced = $this->revenue->invoicedPerSeller($from, $to, null);
            $paid = $this->revenue->paidPerSeller($from, $to, null);
            $sellers = $goals->map(fn (SalesGoal $goal): SalesGoalPaymentUser => $this->closeSeller($payment, $goal, $period, $invoiced, $paid));

            $sum = fn (string $key): string => $sellers->reduce(
                fn (string $total, SalesGoalPaymentUser $seller): string => bcadd($total, $seller->{$key}, 2),
                '0.00'
            );
            $payment->update([
                'bonus_amount' => $sum('bonus_amount'),
                'commission_amount' => $sum('commission_amount'),
                'total_amount' => $sum('total_amount'),
            ]);

            return $payment;
        });
    }

    /**
     * Keeps the closing and its statements as history and releases its records for the next closing.
     */
    public function destroy(SalesGoalPayment $payment): void
    {
        if (SalesGoalPayment::query()->whereDate('period', '>', $payment->period)->exists()) {
            $this->fail(__('Only the latest closed period can be deleted.'));
        }

        DB::transaction(function () use ($payment): void {
            foreach (SalesMetric::cases() as $metric) {
                $metric->modelClass()::withTrashed()
                    ->where('sales_goal_payment_id', $payment->id)
                    ->toBase()
                    ->update(['sales_goal_payment_id' => null]);
            }

            $payment->delete();
        });
    }

    /**
     * @return Collection<int, SalesGoal>
     */
    private function closableGoals(Carbon $period): Collection
    {
        if ($period->gt(now()->startOfMonth())) {
            $this->fail(__('A future period cannot be closed.'));
        }

        $lastClosed = SalesGoalPayment::query()->max('period');

        if ($lastClosed !== null && Carbon::parse($lastClosed)->isSameDay($period)) {
            $this->fail(__('The period is already closed.'));
        }

        if ($lastClosed !== null && Carbon::parse($lastClosed)->gt($period)) {
            $this->fail(__('The period must be later than the last closed period.'));
        }

        $goals = SalesGoal::query()->with('metrics')->effectiveAt($period)->orderBy('user_id')->get();

        if ($goals->isEmpty()) {
            $this->fail(__('There are no goals for this period.'));
        }

        return $goals;
    }

    /**
     * @param  Collection<int, mixed>  $invoiced  user_id => amount
     * @param  Collection<int, mixed>  $paid  user_id => amount
     */
    private function closeSeller(
        SalesGoalPayment $payment,
        SalesGoal $goal,
        Carbon $period,
        Collection $invoiced,
        Collection $paid,
    ): SalesGoalPaymentUser {
        $items = $this->calculator->pendingItems($goal, $period);
        $result = $this->calculator->evaluateItems($goal, $items);

        $seller = SalesGoalPaymentUser::query()->create([
            ...Arr::except($result, ['eligible', 'metrics']),
            'sales_goal_payment_id' => $payment->id,
            'user_id' => $goal->user_id,
            'sales_goal_id' => $goal->id,
            'commission_base' => $this->calculator->commissionBase($items[SalesMetric::PaidInvoices->value]),
            'invoiced_amount' => $this->calculator->round($invoiced->get($goal->user_id, 0)),
            'paid_amount' => $this->calculator->round($paid->get($goal->user_id, 0)),
        ]);
        $this->storeMetrics($seller, $result['metrics'], $items);
        $this->markApplied($payment, $items);

        return $seller;
    }

    /**
     * Every metric is stored, the weighed ones first in the order of the goal so the stored result
     * lists them like the live one.
     *
     * @param  list<array<string, mixed>>  $weighed  as returned in SalesGoalCalculator::evaluate()
     * @param  array<string, Collection<int, object>>  $items
     */
    private function storeMetrics(SalesGoalPaymentUser $seller, array $weighed, array $items): void
    {
        $rows = collect($weighed)->keyBy('metric');

        foreach (SalesMetric::cases() as $metric) {
            $rows->put($metric->value, [
                ...$rows->get($metric->value, ['metric' => $metric->value]),
                'records' => $items[$metric->value]->count(),
                'actual' => $metric->unit() === 'count'
                    ? $items[$metric->value]->count()
                    : $this->calculator->amount($items[$metric->value]),
            ]);
        }

        $seller->metrics()->createMany($rows->values()->all());
    }

    /**
     * @param  array<string, Collection<int, object>>  $items
     */
    private function markApplied(SalesGoalPayment $payment, array $items): void
    {
        foreach ($items as $metric => $records) {
            foreach ($records->pluck('item_id')->chunk(500) as $ids) {
                SalesMetric::from($metric)->modelClass()::query()
                    ->whereIn('id', $ids->all())
                    ->whereNull('sales_goal_payment_id')
                    ->toBase()
                    ->update(['sales_goal_payment_id' => $payment->id]);
            }
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['period' => $message]);
    }
}
