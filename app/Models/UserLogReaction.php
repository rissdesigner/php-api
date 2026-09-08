<?php

namespace App\Models;

use App\Enums\LogReaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserLogReaction extends Model
{
    protected $fillable = [
        'user_log_id',
        'user_id',
        'reaction',
    ];

    protected function casts(): array
    {
        return [
            'reaction' => LogReaction::class,
        ];
    }

    public function userLog(): BelongsTo
    {
        return $this->belongsTo(UserLog::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
