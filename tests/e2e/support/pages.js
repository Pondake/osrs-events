import { eventId, user } from './db.js';

/** The page types the layout and colour passes read, by the seat that sees them. */
export const EVENT_TITLES = [
    'E2E Ladder',
    'The Grand Midsummer Clan Championship of Old School RuneScape — Season Four',
    'Ended last week',
    'Starts next month',
    'On hold',
    'Zulrah sprint',
    'Invite only night',
    'Teams of four',
    'Photo finish',
    'E2E Battle',
    'E2E Battle setup',
];

export const PAGES = {
    anonymous: () => [
        '/',
        '/osrs-snakes-and-ladders',
        '/osrs-clan-events',
        '/osrs-event-ideas',
        '/osrs-bingo',
        '/osrs-skill-race',
        '/osrs-drop-race',
        '/about',
        '/feedback',
        '/privacy',
        '/terms',
        '/events',
        '/events?type=battleship',
        '/login',
        '/register',
        '/forgot-password',
        ...EVENT_TITLES.map((title) => `/events/${eventId(title)}`),
        `/events/${eventId('E2E Ladder')}/participants`,
    ],
    member: () => [
        '/my-events',
        '/teams',
        '/settings/profile',
        '/settings/account',
        '/settings/connections',
        '/settings/notifications',
        '/settings/animations',
    ],
    owner: () => [`/events/${eventId('E2E Ladder')}/progress`],
    admin: () => [
        '/admin',
        '/admin/users',
        `/admin/users/${user('e2e_owner').id}`,
        `/admin/users/${user('e2e_member').id}`,
        '/admin/events',
        '/admin/tasks',
        '/admin/boss-icons',
        '/admin/blueprints',
        '/admin/site',
        '/admin/content',
        '/admin/content/privacy',
        '/admin/invites',
        '/admin/feedback',
        '/admin/audit',
        '/admin/diagnostics',
        '/admin/diagnostics/push',
        '/admin/diagnostics/mail',
        '/admin/diagnostics/schedule',
        '/admin/diagnostics/wom',
    ],
};

/** The three numbers of the pass, plus the width the browser really has. */
export function measure() {
    const root = document.documentElement;
    const wide = [...document.querySelectorAll('body *')]
        .filter((element) => element.getBoundingClientRect().right > root.clientWidth + 1)
        .slice(0, 3)
        .map((element) => `${element.tagName.toLowerCase()}.${String(element.className).split(' ')[0]}`.slice(0, 50));
    // The target a finger gets: the box, grown by an absolutely placed
    // ::before that reaches past it. A link inside a sentence is exempt, as
    // WCAG 2.5.8 exempts it.
    const reach = (element) => {
        const box = element.getBoundingClientRect();
        const before = getComputedStyle(element, '::before');
        const grow = before.position === 'absolute' && before.content !== 'none'
            ? -Math.min(0, parseFloat(before.top) || 0) - Math.min(0, parseFloat(before.bottom) || 0)
            : 0;

        return box.height + grow;
    };
    const small = [...document.querySelectorAll('button, a[href]')].filter((element) => {
        const box = element.getBoundingClientRect();

        // A picture made of live components: nobody can tap what is inert.
        if (element.closest('[inert]')) return false;
        if (getComputedStyle(element).display === 'inline') return false;

        return box.width > 0 && box.height > 0 && reach(element) < 44;
    }).map((element) => {
        const text = (element.getAttribute('aria-label') || element.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 30);

        return `${element.tagName.toLowerCase()} "${text}" ${Math.round(reach(element))}px`;
    });

    return { dark: root.classList.contains('dark'), width: root.clientWidth, overflow: root.scrollWidth - root.clientWidth, wide, under44: small };
}
