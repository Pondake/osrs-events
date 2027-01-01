import { expect, hydrated } from '../fixtures.js';
import { eventId, query, run } from './db.js';

/** The two empty grids of E2eSeeder, hosted by the admin seat. */
export const BOARD = 'E2E Empty board';
export const CARD = 'E2E Empty card';

export function reset() {
    run('DELETE FROM tiles WHERE board_id = (SELECT id FROM boards WHERE event_id = ?)', [eventId(BOARD)]);
    run(
        `UPDATE bingo_squares SET title_override = NULL, task_id = NULL, is_wildcard = 0, required_count = 1, min_quantity = 1, obtain = 'any', points = 1
         WHERE bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)`,
        [eventId(CARD)],
    );
}

export const savedTile = (position) =>
    query(
        `SELECT type, target_position, title_override, required_count FROM tiles
         WHERE position = ? AND board_id = (SELECT id FROM boards WHERE event_id = ?)`,
        [position, eventId(BOARD)],
    )[0];

export const tile = (page, position) => page.locator(`[data-tile-position="${position}"]`);
export const open = (page, position) => tile(page, position).getByRole('button').first().click();

export const searchFor = (page, text) => page.getByRole('combobox', { name: /Search the OSRS Wiki/ }).fill(text);

export async function save(page) {
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
}

export async function visit(as, title, seat = 'admin') {
    const page = await as(seat);

    await page.route('**/wiki/search*', (route) => route.fulfill({ json: { results: [] } }));
    await page.goto(`/events/${eventId(title)}`);
    await hydrated(page);

    return page;
}

/** Through the warning an admin gets, once per event, on one they do not host. */
export async function editAnyway(page) {
    const warning = page.getByRole('dialog', { name: "This isn't your event" });

    await warning.getByRole('button', { name: 'Edit anyway' }).click();
    await expect(warning).toHaveCount(0);
}
