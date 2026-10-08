<?php

namespace App\Models;

use App\Enums\SalesMetric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesGoalPaymentItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'sales_goal_payment_id',
        'metric',
        'item_id',
        'amount',
        'commission_amount',
    ];

    protected function casts(): array
    {
        return [
            'metric' => SalesMetric::class,
            'amount' => 'decimal:2',
            'commission_amount' => 'decimal:2',
        ];
    }

    public function salesGoalPayment(): BelongsTo
    {
        return $this->belongsTo(SalesGoalPayment::class);
    }
}
