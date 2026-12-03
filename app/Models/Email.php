<?php

namespace App\Models;

use App\Concerns\AppliesListFilters;
use App\Concerns\VisibleToOwner;
use App\Enums\EmailStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Email extends Model
{
    use AppliesListFilters, VisibleToOwner;

    protected $fillable = [
        'parent_id',
        'user_id',
        'subject',
        'body',
        'to',
        'bcc',
        'documentable_type',
        'documentable_id',
        'status',
        'error',
        'sent_at',
        'created_by',
    ];

    protected $hidden = [
        'error',
    ];

    protected function casts(): array
    {
        return [
            'status' => EmailStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin() || $this->user_id === $user->id || $this->created_by === $user->id) {
            return true;
        }

        $document = $this->documentable;

        if ($document === null || ! method_exists($document, 'isVisibleTo')) {
            return false;
        }

        if (method_exists($document, 'sale')) {
            $document->loadMissing('sale');
        }

        if ($document->isVisibleTo($user)) {
            return true;
        }

        // An email sent from an event is logged on the event's contact, so whoever sees that contact can open it.
        return $document instanceof Event && $document->contact?->isVisibleTo($user) === true;
    }

    /**
     * @param  Builder<Email>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $column => $value) {
            match ($column) {
                'subject', 'to', 'bcc' => $query->whereLikeUnaccent(
                    'emails.'.$column,
                    '%'.$this->escapeLike((string) $value).'%'
                ),
                'status', 'created_by', 'user_id' => $this->constrainExactOrIn(
                    $query,
                    'emails.'.$column,
                    (string) $value
                ),
                'documentable_type' => $this->constrainExactOrIn(
                    $query,
                    'emails.documentable_type',
                    (string) $value
                ),
                'documentable_id', 'id' => $query->where('emails.'.$column, $value),
                'created_at', 'sent_at' => $this->constrainDateRange(
                    $query,
                    'emails.'.$column,
                    (string) $value
                ),
                default => null,
            };
        }
    }

    /**
     * @param  Builder<Email>  $query
     */
    public function scopeApplySort(Builder $query, string $column, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if (! in_array($column, ['id', 'subject', 'status', 'created_at', 'sent_at'], true)) {
            $query->orderBy('emails.id');

            return;
        }

        $query->orderBy('emails.'.$column, $direction);
    }
}
