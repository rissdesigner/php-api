<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContactEvent extends Pivot
{
    use SoftDeletes;

    protected $table = 'contact_event';

    public $incrementing = true;

    public $timestamps = false;

    protected $fillable = [
        'contact_id',
        'event_id',
        'confirmed',
        'attended',
    ];

    protected function casts(): array
    {
        return [
            'confirmed' => 'boolean',
            'attended' => 'boolean',
        ];
    }
}
