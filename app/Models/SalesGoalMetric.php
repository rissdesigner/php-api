<?php

namespace App\Models;

use App\Enums\SalesMetric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesGoalMetric extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'sales_goal_id',
        'metric',
        'target',
        'weight',
    ];

    protected function casts(): array
    {
        return [
            'metric' => SalesMetric::class,
            'target' => 'decimal:2',
            'weight' => 'decimal:2',
        ];
    }

    public function salesGoal(): BelongsTo
    {
        return $this->belongsTo(SalesGoal::class);
    }
}
