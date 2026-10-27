<?php

namespace App\Concerns;

use App\Enums\SalesMetric;
use App\Services\SalesGoalCalculator;
use App\Services\SalesGoalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Lets a listing show exactly the records a goal metric counted (filter[sales_goal]=<user_id>:<YYYY-MM>),
 * reusing the query of GET /sales-goals/compliance so both totals always match, or the ones a closing
 * applied to a seller (filter[sales_goal_payment]=<sales_goal_payment_id>:<user_id>).
 */
trait FiltersBySalesGoal
{
    /**
     * @param  Builder<*>  $query
     */
    public function scopeCountedInSalesGoal(Builder $query, string $value): void
    {
        [$userId, $period] = explode(':', $value, 2);

        $query->whereIn($this->qualifyColumn('id'), app(SalesGoalService::class)->countedItemIds(
            SalesMetric::forModel($this),
            (int) $userId,
            Carbon::createFromFormat('!Y-m', $period),
        ));
    }

    /**
     * @param  Builder<*>  $query
     */
    public function scopeAppliedInSalesGoalPayment(Builder $query, string $value): void
    {
        [$paymentId, $userId] = explode(':', $value, 2);

        $query->whereIn($this->qualifyColumn('id'), app(SalesGoalCalculator::class)->appliedItemIds(
            SalesMetric::forModel($this),
            (int) $paymentId,
            (int) $userId,
        ));
    }
}
