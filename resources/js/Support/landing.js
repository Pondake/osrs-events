/**
 * Which pages wear the branding, and which stay plain.
 *
 * The site is two things at once. The landing and content pages are where
 * somebody decides whether to bother — they get the torch-lit panel look the
 * coming-soon page introduced. Everything else is where people run their
 * events, and decoration there is something to look past on the way to a form
 * they have opened forty times.
 *
 * Keyed on the Inertia component name, the same handle AppRoot already uses
 * to decide chrome — it is the one thing the shell reliably knows about the
 * page it is rendering.
 */
export const LANDING_PAGES = [
    'Home',
    'SnakesAndLadders',
    'OsrsClanEvents',
    'OsrsEventIdeas',
    'OsrsBingo',
    'OsrsBingoTileIdeas',
    'OsrsSkillRace',
    'OsrsDropRace',
    'OsrsBattleship',
    // Every CMS page — privacy, terms, donate. They are read by the same
    // people, in the same frame of mind, and they are what a search result
    // lands on.
    'Page',
    // /about was one of those until 2026-09-07 and is its own component now,
    // so it needs naming here in its own right.
    'About',
    // The error page, for the same reason: a dead link from a search result
    // is somebody's first sight of the site, and the panel treatment is what
    // makes it read as a page rather than as a crash.
    'Error',
    'Supporters',
];

export function isLandingPage(component) {
    return LANDING_PAGES.includes(String(component ?? ''));
}

/**
 * Which pattern the generative background draws behind a landing page.
 *
 * Every page that has a field gets its own, picked for what the page is: every
 * rune on the home page, every skill on /about, bones on a dead link, keys on
 * the privacy policy, scrolls on the terms, treasure on the page that thanks
 * the people who chipped in. The page that sells an event type
 * would get the shape of that event — the bingo card's diamond lattice, a
 * Snakes & Ladders board — and the plain tile is the fallback.
 *
 * Only landing pages are asked — the caller gates on isLandingPage() first.
 * That gate is the whole point: this belongs on the pages people read, not
 * behind a bingo card somebody is playing or a scoreboard that is moving.
 */
const MOTIFS = {
    Home: 'runes',
    About: 'skills',
    Error: 'bones',
    Page: 'runes',
    Supporters: 'treasure',
    OsrsBingo: 'bingo',
    SnakesAndLadders: 'ladder',
};

/** Every CMS page renders through `Page`, so those are told apart by address. */
const PAGE_MOTIFS = {
    '/privacy': 'keys',
    '/terms': 'scrolls',
};

/**
 * The landing pages with no field behind their content.
 *
 * Every page that explains an event type: a heading, a paragraph and a table
 * of contents from the first line down, and a pattern behind that is one
 * thing too many on a screen that is already busy. They keep the torch light,
 * which is what LANDING_PAGES is for, and get the field beside the content
 * instead: see GUTTER_MOTIFS.
 *
 * It means `bingo` and `ladder` above are currently unreachable: the two
 * pages that ask for them are on this list. They stay wired rather than
 * deleted because "not yet" is what this is.
 */
const NO_BACKGROUND = [
    'OsrsBingo',
    'OsrsBingoTileIdeas',
    'OsrsSkillRace',
    'OsrsDropRace',
    'OsrsBattleship',
    'OsrsClanEvents',
    'OsrsEventIdeas',
    'SnakesAndLadders',
];

/** The motif for a landing page, or null where the field is off. */
export function backgroundMotif(component, url = '') {
    const name = String(component ?? '');

    if (NO_BACKGROUND.includes(name)) return null;

    return (name === 'Page' && PAGE_MOTIFS[String(url).split(/[?#]/)[0]]) || (MOTIFS[name] ?? 'tiles');
}

/**
 * The landing pages that take the pattern at half strength.
 *
 * Everything else on this list opens on a hero — a heading, a line of copy
 * and a couple of buttons over open space — and carries the field at full
 * strength happily. `Page` is the CMS one: privacy, terms, donate. Those are
 * a wall of text from the first line down, and the same strength behind a
 * paragraph somebody is actually reading is clutter rather than texture.
 *
 * The same split collectopoly makes on `route.meta.layout`, decided here on
 * the component name because that is what the shell knows about the page.
 */
const QUIET_PAGES = ['Page', 'Supporters'];

export function backgroundIsHero(component) {
    return ! QUIET_PAGES.includes(String(component ?? ''));
}

/**
 * The event pages and the guides that explain them get the field beside their
 * content, never behind it: see `gutters` in AppBackground.
 */
const GUTTER_MOTIFS = {
    OsrsBingo: 'runes',
    OsrsBingoTileIdeas: 'runes',
    OsrsSkillRace: 'skills',
    OsrsDropRace: 'treasure',
    OsrsBattleship: 'treasure',
    OsrsClanEvents: 'runes',
    OsrsEventIdeas: 'runes',
    SnakesAndLadders: 'runes',
    'Boards/Index': 'runes',
    'Boards/Mine': 'runes',
    BoardShow: 'runes',
    'Events/Bingo': 'runes',
    'Events/SkillRace': 'skills',
    'Events/Battleship': 'sea',
    'Events/Participants': 'runes',
};

export function gutterMotif(component) {
    return GUTTER_MOTIFS[String(component ?? '')] ?? null;
}

/**
 * The header links that still go somewhere while the site is locked.
 *
 * Only these, because a nav full of links that bounce straight back to the
 * lock screen is a menu of dead ends. This is the header's list, not the
 * lock's — EnsureSiteUnlocked decides by route name and lets every CMS page
 * through, including ones an admin adds later. The footer links to those and
 * needs no filtering; the header does not link to them at all.
 */
export const PUBLIC_PATHS = [
    '/',
    '/osrs-snakes-and-ladders',
    '/osrs-clan-events',
    '/osrs-event-ideas',
    '/osrs-bingo',
    '/osrs-skill-race',
    '/osrs-drop-race',
    '/osrs-battleship',
    '/about',
];

export function isPublicPath(path) {
    return PUBLIC_PATHS.includes(String(path ?? ''));
}
