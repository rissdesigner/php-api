<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesGoalPaymentUser extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'sales_goal_payment_id',
        'user_id',
        'sales_goal_id',
        'score',
        'threshold_percent',
        'bonus_base',
        'bonus_amount',
        'commission_percent',
        'commission_amount',
        'total_amount',
        'commission_base',
        'invoiced_amount',
        'paid_amount',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'threshold_percent' => 'decimal:2',
            'bonus_base' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'commission_percent' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'commission_base' => 'decimal:2',
            'invoiced_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function salesGoalPayment(): BelongsTo
    {
        return $this->belongsTo(SalesGoalPayment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function salesGoal(): BelongsTo
    {
        return $this->belongsTo(SalesGoal::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(SalesGoalPaymentMetric::class)->orderBy('id');
    }

    /**
     * The stored result, shaped like SalesGoalCalculator::evaluate(). Only the metrics the goal
     * weighed are part of it; the rest are stored for the detail of compliance().
     *
     * @return array<string, mixed>
     */
    public function result(): array
    {
        return [
            'score' => $this->score,
            'threshold_percent' => $this->threshold_percent,
            'eligible' => bccomp($this->score, $this->threshold_percent, 2) > 0,
            'bonus_base' => $this->bonus_base,
            'bonus_amount' => $this->bonus_amount,
            'commission_percent' => $this->commission_percent,
            'commission_amount' => $this->commission_amount,
            'total_amount' => $this->total_amount,
            'metrics' => $this->metrics
                ->whereNotNull('weight')
                ->map(fn (SalesGoalPaymentMetric $metric): array => $metric->result())
                ->values()
                ->all(),
        ];
    }
}
