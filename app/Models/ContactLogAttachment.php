<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContactLogAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'contact_log_id',
        'path',
        'original_name',
    ];

    public function contactLog(): BelongsTo
    {
        return $this->belongsTo(ContactLog::class);
    }
}
