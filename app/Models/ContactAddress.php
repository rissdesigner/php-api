<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContactAddress extends Pivot
{
    use SoftDeletes;

    protected $table = 'contact_address';

    public $incrementing = true;

    public $timestamps = false;

    protected $fillable = [
        'contact_id',
        'address_id',
        'main',
    ];

    protected function casts(): array
    {
        return [
            'main' => 'boolean',
        ];
    }
}
