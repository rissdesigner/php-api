<?php

namespace App\Models;

use App\Enums\RagSourceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RagChunk extends Model
{
    protected $fillable = [
        'source_type',
        'source_id',
        'contact_id',
        'title',
        'page',
        'chunk_index',
        'content',
        'content_hash',
        'embedding_model',
        'embedding',
        'source_date',
    ];

    protected $hidden = [
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'source_type' => RagSourceType::class,
            'source_id' => 'integer',
            'page' => 'integer',
            'chunk_index' => 'integer',
            'source_date' => 'datetime',
            'distance' => 'float',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
