<?php

namespace App\Models;

use App\Enums\SalesMetric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesGoalPaymentMetric extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'sales_goal_payment_user_id',
        'metric',
        'target',
        'weight',
        'records',
        'actual',
        'progress',
        'capped_progress',
        'contribution',
    ];

    protected function casts(): array
    {
        return [
            'metric' => SalesMetric::class,
            'target' => 'decimal:2',
            'weight' => 'decimal:2',
            'records' => 'integer',
            'actual' => 'decimal:2',
            'progress' => 'decimal:2',
            'capped_progress' => 'decimal:2',
            'contribution' => 'decimal:2',
        ];
    }

    public function salesGoalPaymentUser(): BelongsTo
    {
        return $this->belongsTo(SalesGoalPaymentUser::class);
    }

    /**
     * Shaped like a metric of SalesGoalCalculator::evaluate(), where count metrics have no decimals.
     *
     * @return array<string, mixed>
     */
    public function result(): array
    {
        return [
            'metric' => $this->metric->value,
            'target' => $this->target,
            'weight' => $this->weight,
            'actual' => $this->metric->unit() === 'count' ? (string) $this->records : $this->actual,
            'progress' => $this->progress,
            'capped_progress' => $this->capped_progress,
            'contribution' => $this->contribution,
        ];
    }
}
