<?php

namespace App\Models;

use App\Models\Concerns\FollowedByPlugin;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One square on a bingo card. Row-major, zero-based position, matching
 * `tiles.position` so both grids read the same way.
 */
class BingoSquare extends Model
{
    use FollowedByPlugin, HasUuids;

    protected $fillable = ['bingo_card_id', 'position', 'task_id', 'title_override', 'points', 'min_quantity', 'gathered', 'required_count', 'is_wildcard', 'revealed_at'];

    protected $casts = ['position' => 'integer', 'points' => 'integer', 'min_quantity' => 'integer', 'gathered' => 'boolean', 'required_count' => 'integer', 'is_wildcard' => 'boolean', 'revealed_at' => 'datetime'];

    public function card(): BelongsTo
    {
        return $this->belongsTo(BingoCard::class, 'bingo_card_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function completions(): HasMany
    {
        return $this->hasMany(BingoCompletion::class);
    }

    /**
     * What to show on the square. An override wins over the task's title so
     * an event can reword one square without editing a shared Task.
     */
    public function label(): ?string
    {
        // No fallback for a wildcard. It draws a star, which says what it is
        // more clearly than the word does, and printing "Free square" under
        // the star is the label saying it twice. An override still wins, so
        // a host who wants one can name it whatever they like.
        return $this->title_override ?: $this->task?->title;
    }
}
