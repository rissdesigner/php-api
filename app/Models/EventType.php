<?php

namespace App\Models;

use App\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventType extends Model
{
    use HasLocalizedName, SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'name',
        'name_spanish',
    ];

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
