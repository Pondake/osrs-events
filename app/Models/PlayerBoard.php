<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlayerBoard extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'board_id', 'team_id', 'current_position', 'dice_rolls_today', 'last_roll_date', 'move_seq', 'last_move_from', 'last_move_landed', 'last_move_jump'];

    protected $casts = [
        'last_roll_date' => 'datetime',
    ];

    /** The stored counter is only reset by the next roll, so yesterday's still reads as used. */
    public function rollsToday(): int
    {
        return $this->last_roll_date?->isToday() ? (int) $this->dice_rolls_today : 0;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function completedTiles(): HasMany
    {
        return $this->hasMany(CompletedTile::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(BoardMove::class)->orderBy('seq');
    }
}
