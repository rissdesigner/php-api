<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    use AppliesListFilters;

    protected $fillable = [
        'user_id',
        'contact_id',
        'title',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }

    /**
     * @param  Builder<AiConversation>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                // Questions and answers are both messages; the title is only the start of the first question.
                'search' => $query->whereHas(
                    'messages',
                    fn (Builder $message) => $message->whereLikeUnaccent(
                        'ai_messages.content',
                        '%'.$this->escapeLike((string) $value).'%'
                    )
                ),
                default => null,
            };
        }
    }
}
