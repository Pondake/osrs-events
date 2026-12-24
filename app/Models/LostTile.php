<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** An approved tile a snake took back. It no longer counts on the board, only in the summary afterwards. */
class LostTile extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['player_board_id', 'tile_id', 'marked_by', 'completed_at', 'lost_at'];

    protected $casts = [
        'completed_at' => 'datetime',
        'lost_at' => 'datetime',
    ];

    /** Call before the claims are deleted. Answers how many were kept. */
    public static function keep(PlayerBoard $playerBoard, Collection $tileIds): int
    {
        $claims = CompletedTile::where('player_board_id', $playerBoard->id)
            ->whereIn('tile_id', $tileIds)
            ->where('status', 'APPROVED')
            ->whereHas('tile', fn ($q) => $q->whereNotNull('task_id')->orWhereNotNull('title_override'))
            ->get();

        foreach ($claims as $claim) {
            self::create([
                ...$claim->only(['player_board_id', 'tile_id', 'marked_by', 'completed_at']),
                'lost_at' => now(),
            ]);
        }

        return $claims->count();
    }

    public function playerBoard(): BelongsTo
    {
        return $this->belongsTo(PlayerBoard::class);
    }

    public function tile(): BelongsTo
    {
        return $this->belongsTo(Tile::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
