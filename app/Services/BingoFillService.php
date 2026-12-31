<?php

namespace App\Services;

use App\Models\BingoCard;
use App\Models\BingoSquare;
use Illuminate\Support\Facades\DB;

/**
 * Random tasks for a bingo card: every empty square at once, or a new roll
 * for the squares a host points at. Free squares are never touched, and no
 * task lands on the card twice: a square left empty is better than a card of
 * repeats.
 */
class BingoFillService
{
    public function __construct(private RandomTaskPicker $picker) {}

    /**
     * @param  array<int, int>|null  $positions  null fills every empty square
     * @return array{filled: int, left: int}
     */
    public function fill(BingoCard $card, ?array $positions = null): array
    {
        return DB::transaction(function () use ($card, $positions) {
            $squares = $card->squares()->orderBy('position')->get();

            $targets = $squares
                ->reject(fn (BingoSquare $square) => $square->is_wildcard)
                ->filter(fn (BingoSquare $square) => $positions === null
                    ? $square->task_id === null && blank($square->title_override)
                    : in_array($square->position, $positions, true))
                ->values();

            // The squares being rerolled count as in use too, so a new roll
            // lands on a different task rather than the one it replaces.
            $taskIds = $this->picker->pickUnused($targets->count(), $squares->pluck('task_id'));
            $counts = $this->picker->counts($taskIds);

            foreach ($targets as $i => $square) {
                if (! isset($taskIds[$i])) {
                    break;
                }

                $square->update([
                    'task_id' => $taskIds[$i],
                    'title_override' => null,
                    'min_quantity' => 1,
                    'gathered' => false,
                    'required_count' => $counts[$taskIds[$i]],
                ]);
            }

            $filled = min($targets->count(), count($taskIds));

            return ['filled' => $filled, 'left' => $targets->count() - $filled];
        });
    }
}
