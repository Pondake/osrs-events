<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One team's shot at one square. Whether it hit is never stored: it follows from the ships. */
class BattleShot extends Model
{
    use HasUuids;

    protected $fillable = [
        'battle_square_id', 'team_id', 'marked_by', 'completed_via', 'plugin_completion_id', 'is_free', 'status',
        'claimed_at', 'proof_url', 'note', 'rsn', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected $casts = ['is_free' => 'boolean', 'claimed_at' => 'datetime', 'reviewed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (BattleShot $shot) {
            $shot->claimed_at ??= now();
        });
    }

    public function square(): BelongsTo
    {
        return $this->belongsTo(BattleSquare::class, 'battle_square_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function pluginCompletion(): BelongsTo
    {
        return $this->belongsTo(PluginCompletion::class);
    }
}
