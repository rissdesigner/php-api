<?php

namespace App\Models;

use App\Enums\LogReaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleLogReaction extends Model
{
    protected $fillable = [
        'sale_log_id',
        'user_id',
        'reaction',
    ];

    protected function casts(): array
    {
        return [
            'reaction' => LogReaction::class,
        ];
    }

    public function saleLog(): BelongsTo
    {
        return $this->belongsTo(SaleLog::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
