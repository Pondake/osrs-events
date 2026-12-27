<?php

namespace App\Support;

use App\Models\Supporter;
use Illuminate\Support\Facades\Cache;

/**
 * Made-up supporters an admin puts in the camp on /supporters to see it fill up.
 * Shown to admins only, and gone by themselves after a day.
 */
class SupportersDemo
{
    private const KEY = 'supporters.demo';

    /** Per kind. More than the largest camp holds, so the list below it can be tried too. */
    public const MAX = 40;

    private const NAMES = [
        'person' => ['Oak Wren', 'Mossy Pike', 'Lumbro', 'Sir Fletch', 'Runa Vale', 'Gorse', 'Tin Badger', 'Old Marl', 'Peat Fox', 'Wyn Ash', 'Cinder Jo', 'Brackwell', 'Nettle', 'Dusk Otter', 'Hob Quill', 'Salt Merrin'],
        'clan' => ['Iron Lanterns', 'Bog Company', 'The Late Shift', 'Copper Crows', 'Northern Pines', 'Tea and Tears', 'Low Tide', 'Barrow Bakers'],
    ];

    /** @return string[] the kind of each one, in the order they came */
    public static function kinds(): array
    {
        return Cache::get(self::KEY, []);
    }

    /** @return array{person: int, clan: int} */
    public static function counts(): array
    {
        return [...array_fill_keys(Supporter::KINDS, 0), ...array_count_values(self::kinds())];
    }

    public static function add(string $kind): void
    {
        self::change(fn (array $kinds) => (array_count_values($kinds)[$kind] ?? 0) < self::MAX ? [...$kinds, $kind] : $kinds);
    }

    /** The one of this kind that came last goes first. */
    public static function remove(string $kind): void
    {
        self::change(function (array $kinds) use ($kind) {
            $last = array_key_last(array_filter($kinds, fn (string $k) => $k === $kind));
            unset($kinds[$last ?? -1]);

            return array_values($kinds);
        });
    }

    public static function clear(): void
    {
        Cache::forget(self::KEY);
    }

    /** @return array<int, array{id: string, name: string, kind: string, link: null, roles: string[]}> */
    public static function supporters(): array
    {
        $seen = [];

        return array_map(function (string $kind) use (&$seen) {
            $n = $seen[$kind] = ($seen[$kind] ?? -1) + 1;
            $names = self::NAMES[$kind];
            $round = intdiv($n, count($names));

            return [
                'id' => "demo-{$kind}-{$n}",
                'name' => $names[$n % count($names)].($round > 0 ? ' '.($round + 1) : ''),
                'kind' => $kind,
                'link' => null,
                'roles' => [Supporter::ROLES[$n % count(Supporter::ROLES)]],
            ];
        }, self::kinds());
    }

    /** Behind a lock: quick presses on plus overlap. */
    private static function change(callable $next): void
    {
        Cache::lock(self::KEY.'.lock', 5)->block(3, fn () => Cache::put(self::KEY, $next(self::kinds()), now()->addDay()));
    }
}
