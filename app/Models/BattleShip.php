<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a team's ship lies. Secret while it floats: only BattleshipService
 * decides who gets to see one, so never serialize this model directly.
 */
class BattleShip extends Model
{
    use HasUuids;

    protected $fillable = ['battle_sea_id', 'team_id', 'name', 'length', 'position', 'vertical', 'locked_at', 'placed_at_random'];

    protected $hidden = ['position', 'vertical'];

    protected $casts = ['length' => 'integer', 'position' => 'integer', 'vertical' => 'boolean', 'placed_at_random' => 'boolean', 'locked_at' => 'datetime'];

    public function sea(): BelongsTo
    {
        return $this->belongsTo(BattleSea::class, 'battle_sea_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
