<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An idea or a piece of feedback sent through /feedback, signed in or not. */
#[Fillable(['user_id', 'kind', 'message', 'is_spam', 'handled_at'])]
class Feedback extends Model
{
    use HasUuids;

    protected $table = 'feedback';

    public const KINDS = ['idea', 'feedback'];

    /** The lists of the admin page. Spam is in no other list, handled or not. */
    public const STATUSES = ['open', 'handled', 'spam'];

    public const MAX_LENGTH = 2000;

    protected $casts = [
        'is_spam' => 'boolean',
        'handled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'spam' => $query->where('is_spam', true),
            'handled' => $query->where('is_spam', false)->whereNotNull('handled_at'),
            default => $query->where('is_spam', false)->whereNull('handled_at'),
        };
    }
}
