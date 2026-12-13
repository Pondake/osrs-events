<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A half-filled create-event form, kept so it can be picked up again. */
class EventDraft extends Model
{
    use HasUuids;

    public const MAX_PER_USER = 5;

    protected $fillable = ['user_id', 'title', 'type', 'step', 'data'];

    protected $casts = [
        'data' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
