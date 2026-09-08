<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserLogAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_log_id',
        'path',
        'original_name',
    ];

    public function userLog(): BelongsTo
    {
        return $this->belongsTo(UserLog::class);
    }
}
