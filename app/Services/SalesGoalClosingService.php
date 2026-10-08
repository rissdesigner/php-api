<?php

namespace App\Services;

use App\Enums\SalesMetric;
use App\Models\SalesGoal;
use App\Models\SalesGoalPayment;
use App\Models\SalesGoalPaymentItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesGoalClosingService
{
    public function __construct(
        private SalesGoalCalculator $calculator,
        private SequenceService $sequences,
    ) {}

    /**
     * Freezes the seller's result for the period and applies every pending record, even when the
     * seller is not eligible, so each closing starts clean and nothing is paid twice.
     */
    public function close(int $userId, Carbon $period, User $actor): SalesGoalPayment
    {
        return DB::transaction(function () use ($userId, $period, $actor): SalesGoalPayment {
            // Serializes closings of the same seller so two requests cannot apply the same records.
            User::query()->whereKey($userId)->lockForUpdate()->first();

            $goal = $this->closableGoal($userId, $period);
            $items = $this->calculator->pendingItems($goal, $period);
            $invoices = $items[SalesMetric::PaidInvoices->value];
            $counts = collect($items)
                ->except(SalesMetric::PaidInvoices->value)
                ->map(fn (Collection $records): string => (string) $records->count())
                ->all();
            $result = $this->calculator->evaluate($goal, $counts, $invoices);

            $payment = SalesGoalPayment::query()->create([
                ...$result,
                'slug' => $this->sequences->generateFolio('sales_goal_payment'),
                'user_id' => $goal->user_id,
                'sales_goal_id' => $goal->id,
                'period' => $period,
                'created_by' => $actor->id,
            ]);
            $this->storeItems($payment, $goal, $items);

            return $payment;
        });
    }

    public function destroy(SalesGoalPayment $payment): void
    {
        $hasLaterClosing = SalesGoalPayment::query()
            ->where('user_id', $payment->user_id)
            ->whereDate('period', '>', $payment->period)
            ->exists();

        if ($hasLaterClosing) {
            throw ValidationException::withMessages([
                'period' => __('Only the latest closing of the user can be deleted.'),
            ]);
        }

        DB::transaction(function () use ($payment): void {
            $payment->items()->delete();
            $payment->delete();
        });
    }

    private function closableGoal(int $userId, Carbon $period): SalesGoal
    {
        if ($period->gt(now()->startOfMonth())) {
            $this->fail(__('A future period cannot be closed.'));
        }

        $goal = SalesGoal::query()
            ->with('metrics')
            ->where('user_id', $userId)
            ->effectiveAt($period)
            ->first();

        if ($goal === null) {
            $this->fail(__('There is no goal for this user and period.'));
        }

        $lastClosed = SalesGoalPayment::query()->where('user_id', $userId)->max('period');

        if ($lastClosed !== null && Carbon::parse($lastClosed)->isSameDay($period)) {
            $this->fail(__('The period is already closed.'));
        }

        if ($lastClosed !== null && Carbon::parse($lastClosed)->gt($period)) {
            $this->fail(__('The period must be later than the last closed period of the user.'));
        }

        return $goal;
    }

    /**
     * @param  array<string, Collection<int, object>>  $items
     */
    private function storeItems(SalesGoalPayment $payment, SalesGoal $goal, array $items): void
    {
        $rows = [];

        foreach ($items as $metric => $records) {
            $isInvoice = $metric === SalesMetric::PaidInvoices->value;

            foreach ($records as $record) {
                $rows[] = [
                    'sales_goal_payment_id' => $payment->id,
                    'metric' => $metric,
                    'item_id' => $record->item_id,
                    'amount' => $isInvoice ? $this->calculator->round($record->amount) : null,
                    'commission_amount' => $isInvoice ? $this->calculator->commission($goal, $record->commission_base) : null,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            SalesGoalPaymentItem::query()->insert($chunk);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['period' => $message]);
    }
}
