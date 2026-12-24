<?php

namespace App\Support;

/**
 * How a name from the game is compared to a wiki-linked task title.
 *
 * The plugin applies the same rules to decide what to report, so a change
 * here is a change to the API contract in docs/runelite-plugin.md.
 *
 * Only a numeric suffix is dropped: "Prayer potion(4)" is the wiki's
 * "Prayer potion", but "(i)" or "(or)" name a different item.
 */
class RuneliteName
{
    /**
     * Items that only ever drop in another state, under a name the wiki
     * redirects to the item's own page. Taken from the wiki's drop tables
     * (bucket "dropsline"), keeping only charge, fill and repair states:
     * "Yew longbow (u)" and "Ruby amulet (u)" are their own pages and so
     * their own items, and poisoned weapons are left out on purpose.
     */
    private const DROPS_AS = [
        "Amulet of the damned (full)",
        "Archivist's folio (inert)",
        "Barrel of demonic tallow (full)",
        "Boat bottle (empty)",
        "Bottomless milk bucket (empty)",
        "Bracelet of ethereum (uncharged)",
        "Corrupted scythe of vitur (uncharged)",
        "Corrupted tumeken's shadow (uncharged)",
        "Craw's bow (u)",
        "Drygore blowpipe (empty)",
        "Eye of ayak (uncharged)",
        "Facility bottle (empty)",
        "Giant egg sac(full)",
        "Horn of plenty (empty)",
        "Imcando hammer (broken)",
        "Master scroll book (empty)",
        "Obligator (uncharged)",
        "Ring of endurance (uncharged)",
        "Sailors' amulet (inert)",
        "Sanguinesti staff (uncharged)",
        "Scythe of vitur (uncharged)",
        "Strange old lockpick (full)",
        "Thammaron's sceptre (u)",
        "Tome of earth (empty)",
        "Tome of fire (empty)",
        "Tome of water (empty)",
        "Tonalztics of ralos (uncharged)",
        "Torva full helm (damaged)",
        "Torva platebody (damaged)",
        "Torva platelegs (damaged)",
        "Trident of the seas (full)",
        "Trinket of fortuity (inactive)",
        "Tumeken's shadow (uncharged)",
        "Viggora's chainmace (u)",
        "Warped sceptre (uncharged)",
        "Xeric's talisman (inert)",
        "Zorya's tome (uncharged)",
    ];

    public static function normalize(string $name): string
    {
        $name = strip_tags($name);
        $name = str_replace(['_', "\u{00A0}"], ' ', $name);
        $name = str_replace(["'", "\u{2019}", "\u{2018}", '`'], '', $name);
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $name = trim(preg_replace('/\s*\(\d+\)$/u', '', $name));

        return mb_strtolower($name);
    }

    /**
     * Every normalised name a drop of this title can arrive under.
     *
     * @return list<string>
     */
    public static function dropNames(string $title): array
    {
        $name = self::normalize($title);
        $states = array_filter(
            array_map(self::normalize(...), self::DROPS_AS),
            fn (string $drop) => preg_replace('/\s*\([^)]*\)$/', '', $drop) === $name,
        );

        return [$name, ...array_values($states)];
    }

    /** Spaces, underscores and hyphens are the same character in an OSRS name. */
    public static function sameRsn(?string $a, ?string $b): bool
    {
        return self::normalizeRsn($a) !== '' && self::normalizeRsn($a) === self::normalizeRsn($b);
    }

    public static function normalizeRsn(?string $rsn): string
    {
        return mb_strtolower(trim(preg_replace('/[\s_\-]+/u', ' ', (string) $rsn)));
    }
}
