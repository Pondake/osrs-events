<?php

namespace App\Models;

use App\Models\Concerns\FollowedByPlugin;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One task on the sea. Until the sea is dealt, `position` is only its place in the host's list. */
class BattleSquare extends Model
{
    use FollowedByPlugin, HasUuids;

    protected $fillable = ['battle_sea_id', 'position', 'task_id', 'title_override', 'min_quantity', 'gathered', 'required_count'];

    protected $casts = ['position' => 'integer', 'min_quantity' => 'integer', 'gathered' => 'boolean', 'required_count' => 'integer'];

    public function sea(): BelongsTo
    {
        return $this->belongsTo(BattleSea::class, 'battle_sea_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function shots(): HasMany
    {
        return $this->hasMany(BattleShot::class);
    }

    public function label(): ?string
    {
        return $this->title_override ?: $this->task?->title;
    }
}
