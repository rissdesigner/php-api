<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SaleLogAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'sale_log_id',
        'path',
        'original_name',
    ];

    public function saleLog(): BelongsTo
    {
        return $this->belongsTo(SaleLog::class);
    }
}
