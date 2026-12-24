<?php

namespace App\Services;

use App\Models\BattleSea;
use App\Models\BingoCard;
use App\Models\PlayerBoard;
use App\Models\PluginCompletion;
use App\Models\TargetProgress;
use App\Models\Team;
use App\Support\RuneliteName;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * "Do this N times": how far a competitor is toward a square or a tile.
 *
 * Counting is by **distinct kill count per character**, not by report. Three
 * Zalcano kills arrive as three reports carrying kill counts 204, 205 and 206,
 * so the kill count is what says they were three different kills — a report
 * replayed or duplicated by the plugin carries the same one and adds nothing.
 * Two characters both reaching 204 are two kills. A report
 * with no kill count (a plain item drop has none) falls back to its own id,
 * which makes every such report its own event.
 *
 * Both spellings live in `dedupe_key` and the unique index enforces them, so
 * the counting rule is one column and one constraint rather than a query that
 * has to remember it.
 */
class TargetProgressService
{
    private const ECHO_MINUTES = 10;

    /** The competitor a bingo claim is made by — the split competitorFor() makes. */
    public static function bingoKey(array $competitor): string
    {
        return $competitor['team_id'] !== null
            ? "team:{$competitor['team_id']}"
            : "user:{$competitor['user_id']}";
    }

    public static function teamKey(string $teamId): string
    {
        return "team:{$teamId}";
    }

    /** A tile is claimed against a player board, so that is the competitor here. */
    public static function boardKey(PlayerBoard $playerBoard): string
    {
        return "board:{$playerBoard->id}";
    }

    /**
     * Count one report toward a target and answer how far the competitor now
     * is, or null when this report was already counted.
     *
     * Idempotent by construction: a second report of the same kill collides
     * with the unique index and is swallowed, so a retrying plugin cannot
     * walk a square to five on one kill. Null rather than the unchanged
     * total, so a caller can tell a kill that moved the number from a resend
     * that did not — the plugin announces the first and stays quiet on the
     * second.
     */
    public function record(string $kind, string $targetId, string $competitorKey, PluginCompletion $completion): ?int
    {
        $killCount = $completion->context['kill_count'] ?? null;

        if ($this->isEcho($kind, $targetId, $competitorKey, $completion)) {
            return null;
        }

        try {
            TargetProgress::create([
                'kind' => $kind,
                'target_id' => $targetId,
                'competitor_key' => $competitorKey,
                'dedupe_key' => $killCount === null ? "report:{$completion->id}" : 'kc:'.RuneliteName::normalizeRsn($completion->rsn).":{$killCount}",
                'plugin_completion_id' => $completion->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Already counted. Not an error: the plugin resends.
            return null;
        }

        return $this->count($kind, $targetId, $competitorKey);
    }

    /**
     * The same item reaching us by a second road. A new collection log item
     * arrives as the drop and as the "New item added to your collection log"
     * line, a pet as the follower message and that same line. Only the drop
     * carries a kill count, so the unique index cannot see that it is one
     * item, and a "get 2" square would reach 2/2 on a single drop.
     *
     * The log line only ever fires for an item's first copy, so a log report
     * and another report of that item by the same character are one item. The
     * window is wide because raid loot is announced at the end of the raid
     * and taken from the chest minutes later.
     */
    private function isEcho(string $kind, string $targetId, string $competitorKey, PluginCompletion $completion): bool
    {
        $echoSources = ['collection_log', 'pet'];
        $source = $completion->context['source'] ?? null;
        $occurredAt = $completion->occurred_at ?? now();
        $name = RuneliteName::normalize($completion->name);

        return TargetProgress::query()
            ->where('kind', $kind)
            ->where('target_id', $targetId)
            ->where('competitor_key', $competitorKey)
            ->whereHas('pluginCompletion', fn ($q) => $q
                ->where('user_id', $completion->user_id)
                ->whereKeyNot($completion->id)
                ->whereBetween('occurred_at', [$occurredAt->copy()->subMinutes(self::ECHO_MINUTES), $occurredAt->copy()->addMinutes(self::ECHO_MINUTES)]))
            ->with('pluginCompletion')
            ->get()
            ->map(fn (TargetProgress $row) => $row->pluginCompletion)
            ->contains(function (PluginCompletion $other) use ($completion, $name, $source, $echoSources) {
                $otherSource = $other->context['source'] ?? null;

                return RuneliteName::normalize($other->name) === $name
                    && RuneliteName::sameRsn($other->rsn, $completion->rsn)
                    && $otherSource !== $source
                    && (in_array($source, $echoSources, true) || in_array($otherSource, $echoSources, true));
            });
    }

    /** @param  iterable<string>  $tileIds */
    public function forgetTiles(PlayerBoard $playerBoard, iterable $tileIds): void
    {
        TargetProgress::where('kind', 'tile')
            ->where('competitor_key', self::boardKey($playerBoard))
            ->whereIn('target_id', $tileIds)
            ->delete();
    }

    public function count(string $kind, string $targetId, string $competitorKey): int
    {
        return TargetProgress::where('kind', $kind)
            ->where('target_id', $targetId)
            ->where('competitor_key', $competitorKey)
            ->count();
    }

    /**
     * This competitor's progress on a whole card, keyed by square position.
     *
     * Keyed by position rather than id to match the `claims` and `completed`
     * props the bingo page already indexes its grid by.
     *
     * @return array<int, int>
     */
    public function forCard(BingoCard $card, ?array $competitor): array
    {
        if ($competitor === null) {
            return [];
        }

        $positions = $card->squares()->where('required_count', '>', 1)->pluck('position', 'id');

        if ($positions->isEmpty()) {
            return [];
        }

        return TargetProgress::where('kind', 'bingo_square')
            ->whereIn('target_id', $positions->keys())
            ->where('competitor_key', self::bingoKey($competitor))
            ->selectRaw('target_id, count(*) as total')
            ->groupBy('target_id')
            ->pluck('total', 'target_id')
            ->mapWithKeys(fn ($total, $id) => [(int) $positions[$id] => (int) $total])
            ->all();
    }

    /** @return array<int, int> how far a team is on each "do this N times" square, by position */
    public function forSea(BattleSea $sea, ?Team $team): array
    {
        $positions = $team === null || ! $sea->isDealt() ? collect() : $sea->squares()->where('required_count', '>', 1)->pluck('position', 'id');

        return TargetProgress::where('kind', 'battle_square')
            ->whereIn('target_id', $positions->keys())
            ->where('competitor_key', $team === null ? '' : self::teamKey($team->id))
            ->selectRaw('target_id, count(*) as total')
            ->groupBy('target_id')
            ->pluck('total', 'target_id')
            ->mapWithKeys(fn ($total, $id) => [(int) $positions[$id] => (int) $total])
            ->all();
    }

    /**
     * This player board's progress, keyed by tile id — the same key the board
     * page's own `claims` map uses.
     *
     * @return array<string, int>
     */
    public function forPlayerBoard(?PlayerBoard $playerBoard): array
    {
        if ($playerBoard === null) {
            return [];
        }

        return TargetProgress::where('kind', 'tile')
            ->where('competitor_key', self::boardKey($playerBoard))
            ->selectRaw('target_id, count(*) as total')
            ->groupBy('target_id')
            ->pluck('total', 'target_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Every given board's progress, by player board id and then tile id.
     *
     * @param  Collection<int, PlayerBoard>  $playerBoards
     * @return array<string, array<string, int>>
     */
    public function forPlayerBoards(Collection $playerBoards): array
    {
        $ids = $playerBoards->mapWithKeys(fn (PlayerBoard $playerBoard) => [self::boardKey($playerBoard) => $playerBoard->id]);

        return TargetProgress::where('kind', 'tile')
            ->whereIn('competitor_key', $ids->keys())
            ->selectRaw('competitor_key, target_id, count(*) as total')
            ->groupBy('competitor_key', 'target_id')
            ->get()
            ->groupBy(fn (TargetProgress $row) => $ids[$row->competitor_key])
            ->map(fn (Collection $rows) => $rows->pluck('total', 'target_id')->map(fn ($total) => (int) $total)->all())
            ->all();
    }
}
