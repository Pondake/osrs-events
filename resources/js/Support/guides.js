/**
 * The OSRS Events guide pages, in one place. Read them through useGuides(),
 * which leaves out a guide this visitor cannot open yet.
 *
 * The header's Guides dropdown, the home page and the bottom of every guide
 * read this list. `labelKey` rather than a resolved label: callers pass it through
 * `trans()`/`$t()` themselves, so this file carries no i18n dependency of
 * its own.
 */
/**
 * Tailwind classes shared by the guide pages, /about and /beta. Plain classes
 * rather than a scoped style: Tailwind v4 rejects `@apply` there.
 */
export const GUIDE_PROSE = {
    h2: 'text-2xl font-bold text-highlighted mb-4',
    h3: 'text-lg font-semibold text-highlighted mt-8 mb-2',
    p: 'text-muted leading-relaxed mb-4 max-w-3xl',
    list: 'mb-4 space-y-1',
    // A guide section: its own title, or a title beside its content.
    title: 'text-3xl text-highlighted text-balance sm:text-4xl',
    body: 'mt-4 text-muted leading-relaxed text-pretty',
    split: 'grid gap-8 lg:grid-cols-12 lg:gap-12',
    // Two whole sections side by side: further apart once stacked.
    pair: 'grid gap-14 lg:grid-cols-12 lg:gap-12',
    splitLead: 'lg:col-span-5',
    splitBody: 'lg:col-span-7',
};

export const GUIDE_LINKS = [
    { to: '/osrs-snakes-and-ladders', key: 'snakes', labelKey: 'nav.snakes', icon: 'i-lucide-dice-6' },
    { to: '/osrs-bingo', key: 'bingo', labelKey: 'nav.bingo', icon: 'i-lucide-grid-3x3' },
    { to: '/osrs-bingo-tile-ideas', key: 'tile_ideas', labelKey: 'nav.tile_ideas', icon: 'i-lucide-list-checks' },
    { to: '/osrs-skill-race', key: 'skill_race', labelKey: 'nav.skill_race', icon: 'i-lucide-trophy' },
    { to: '/osrs-drop-race', key: 'drop_race', labelKey: 'nav.drop_race', icon: 'i-lucide-swords' },
    { to: '/osrs-battleship', key: 'battleship', labelKey: 'nav.battleship', icon: 'i-lucide-ship', beta: true },
    { to: '/osrs-clan-events', key: 'clan_events', labelKey: 'nav.clan_events', icon: 'i-lucide-users' },
    { to: '/osrs-event-ideas', key: 'event_ideas', labelKey: 'nav.event_ideas', icon: 'i-lucide-lightbulb' },
];
