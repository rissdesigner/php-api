<?php

namespace App\Models;

use App\Enums\AiInsightType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiGeneration extends Model
{
    protected $fillable = [
        'contact_id',
        'event_id',
        'type',
        'provider',
        'model',
        'content',
        'input_tokens',
        'output_tokens',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => AiInsightType::class,
            'content' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
