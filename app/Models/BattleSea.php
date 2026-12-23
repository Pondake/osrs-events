<?php

namespace App\Models;

use App\Models\Concerns\ReviewsClaims;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The payload of a BATTLESHIP event: one grid of tasks, fired at by both teams. */
class BattleSea extends Model
{
    use HasUuids, ReviewsClaims;

    /** Sea size => the ships each team sails on it. */
    public const FLEETS = [
        8 => ['SLOOP' => 4, 'SKIFF' => 3, 'LONGBOAT' => 3, 'RAFT' => 2],
    ];

    protected $fillable = ['event_id', 'size', 'requires_approval', 'trust_runelite_completions', 'free_shot_every', 'dealt_at'];

    protected $casts = [
        'size' => 'integer',
        'requires_approval' => 'boolean',
        'trust_runelite_completions' => 'boolean',
        'free_shot_every' => 'integer',
        'dealt_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function squares(): HasMany
    {
        return $this->hasMany(BattleSquare::class);
    }

    public function ships(): HasMany
    {
        return $this->hasMany(BattleShip::class);
    }

    public function squareCount(): int
    {
        return $this->size * $this->size;
    }

    /** @return array<string, int> ship name => length */
    public function fleet(): array
    {
        return self::FLEETS[$this->size];
    }

    public function isDealt(): bool
    {
        return $this->dealt_at !== null;
    }
}
