import { trans } from 'laravel-vue-i18n';

// How many `events.title_idea_<pool>_<n>` keys each pool has in lang/en.json.
export const TITLE_IDEA_COUNTS = {
    generic: 20,
    snakes_ladders: 6,
    bingo: 6,
    skill_race: 6,
    drop_race: 6,
};

export function titleIdeaKeys(type) {
    const pools = ['generic', String(type ?? '').toLowerCase()].filter((pool) => TITLE_IDEA_COUNTS[pool]);

    return pools.flatMap((pool) => Array.from({ length: TITLE_IDEA_COUNTS[pool] }, (_, i) => `events.title_idea_${pool}_${i + 1}`));
}

/** A title from the pool for this type, never the one already in the field. */
export function randomTitle(type, current = '', random = Math.random) {
    const titles = titleIdeaKeys(type).map((key) => trans(key)).filter((title) => title !== current);

    return titles[Math.floor(random() * titles.length)] ?? current;
}
