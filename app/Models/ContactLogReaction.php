<?php

namespace App\Models;

use App\Enums\LogReaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactLogReaction extends Model
{
    protected $fillable = [
        'contact_log_id',
        'user_id',
        'reaction',
    ];

    protected function casts(): array
    {
        return [
            'reaction' => LogReaction::class,
        ];
    }

    public function contactLog(): BelongsTo
    {
        return $this->belongsTo(ContactLog::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
