<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardMove extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['player_board_id', 'user_id', 'seq', 'rolled', 'from_position', 'landed_position', 'to_position', 'jump', 'tiles_lost', 'created_at'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function playerBoard(): BelongsTo
    {
        return $this->belongsTo(PlayerBoard::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
