<?php

namespace App\Support;

use App\Models\Event;
use App\Models\UserGuild;
use Illuminate\Support\Collection;

/**
 * Event titles without the names of the clans behind them, for the picture on
 * the card: "Fishing Friends Bingo" by the clan Fishing Friends is a bingo.
 */
final class EventArtTitles
{
    private const NOISE = ['the', 'osrs', 'oldschool', 'runescape', 'rs', 'clan', 'cc', 'discord', 'server', 'community', 'official', 'guild'];

    /**
     * Only the titles that had a name in them, keyed by event id. Expects
     * `authors` and `eventTeams.team` to be loaded.
     *
     * @param  Collection<int, Event>  $events
     * @return array<string, string>
     */
    public static function for(Collection $events): array
    {
        $guilds = UserGuild::query()
            ->whereIn('user_id', $events->flatMap(fn (Event $event) => $event->authors->pluck('user_id'))->unique()->values())
            ->toBase()
            ->get(['user_id', 'guild_name'])
            ->groupBy('user_id');

        $titles = [];

        foreach ($events as $event) {
            $names = $event->authors
                ->flatMap(fn ($author) => $guilds->get($author->user_id, collect())->pluck('guild_name'))
                ->concat($event->eventTeams->flatMap(fn ($entry) => [$entry->team?->name, $entry->team?->guild_name]));
            $title = self::without($event->title, $names);

            if ($title !== $event->title) {
                $titles[$event->id] = $title;
            }
        }

        return $titles;
    }

    /** @param  iterable<string|null>  $names */
    public static function without(string $title, iterable $names): string
    {
        $patterns = collect($names)
            ->map(fn (?string $name) => self::words($name ?? ''))
            // One word is as likely to be the subject as the clan: "Zulrah".
            ->filter(fn (array $words) => count($words) > 1)
            ->sortByDesc(fn (array $words) => strlen(implode($words)))
            ->map(fn (array $words) => '/(?<![\p{L}\p{N}])'.implode('[^\p{L}\p{N}]+', array_map(self::pattern(...), $words)).'(?:[\'’]?s)?(?![\p{L}\p{N}])/iu')
            ->unique()
            ->all();

        return trim((string) preg_replace($patterns, ' ', $title));
    }

    /** "The Misfit Toys | OSRS Clan" becomes Misfit, Toys. */
    private static function words(string $name): array
    {
        $name = preg_split('/[|•·:(\[]|\s[-–—]\s/u', $name)[0];
        $words = preg_split('/[^\p{L}\p{N}]+/u', str_replace(["'", '’'], '', $name), flags: PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($words, fn (string $word) => ! in_array(mb_strtolower($word), self::NOISE, true)));
    }

    /** A word with an apostrophe allowed anywhere, since hosts leave them out. */
    private static function pattern(string $word): string
    {
        return implode('[\'’]?', array_map(fn (string $char) => preg_quote($char, '/'), mb_str_split($word)));
    }
}
