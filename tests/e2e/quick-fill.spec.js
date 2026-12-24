import { test, expect, hydrated } from './fixtures.js';
import { eventId, query, run } from './support/db.js';

/** Filling tiles from the board itself. Admins have it while it is in beta. */
const BOARD = 'E2E Empty board';
const CARD = 'E2E Empty card';

const reset = () => {
    run('DELETE FROM tiles WHERE board_id = (SELECT id FROM boards WHERE event_id = ?)', [eventId(BOARD)]);
    run(
        `UPDATE bingo_squares SET title_override = NULL, task_id = NULL, is_wildcard = 0, required_count = 1, points = 1
         WHERE bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)`,
        [eventId(CARD)],
    );
};

test.beforeEach(reset);
test.afterEach(reset);

const savedTile = (position) =>
    query(
        `SELECT type, target_position, title_override, required_count FROM tiles
         WHERE position = ? AND board_id = (SELECT id FROM boards WHERE event_id = ?)`,
        [position, eventId(BOARD)],
    )[0];

const tile = (page, position) => page.locator(`[data-tile-position="${position}"]`);
const open = (page, position) => tile(page, position).getByRole('button').first().click();

const searchFor = (page, text) => page.getByRole('combobox', { name: /Search the OSRS Wiki/ }).fill(text);

async function save(page) {
    await page.getByRole('dialog').getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
}

async function visit(as, title, seat = 'admin') {
    const page = await as(seat);

    await page.route('**/wiki/search*', (route) => route.fulfill({ json: { results: [] } }));
    await page.goto(`/events/${eventId(title)}`);
    await hydrated(page);

    return page;
}

test('types through empty tiles without touching the mouse', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 5);

    const search = page.getByRole('combobox', { name: /Search the OSRS Wiki/ });

    await expect(search).toBeFocused();
    await page.keyboard.type('Kill a cow');
    await expect(page.getByRole('option', { name: /Kill a cow/ })).toBeVisible();
    await expect(page.getByRole('dialog').locator('.animate-spin')).toHaveCount(0);
    await page.keyboard.press('Enter');

    await expect(page.getByRole('spinbutton')).toBeFocused();
    await page.keyboard.type('4');
    await page.keyboard.press('Enter');

    await expect(page.getByRole('dialog', { name: 'Tile 7' })).toBeVisible();
    await expect(search).toBeFocused();
    await expect.poll(() => savedTile(5)).toMatchObject({ title_override: 'Kill a cow', required_count: 4 });

    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(tile(page, 5)).toContainText('Kill a cow');
});

test('drags a ladder onto a higher tile, and refuses a lower one', async ({ as }) => {
    const page = await visit(as, BOARD);

    await tile(page, 12).scrollIntoViewIfNeeded();
    await open(page, 12);

    const drag = async (to) => {
        const piece = page.getByRole('dialog').getByRole('button', { name: 'Ladder' });
        const from = await piece.boundingBox();

        await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
        await page.mouse.down();
        await page.mouse.move(from.x, from.y - 20, { steps: 3 });

        const target = await tile(page, to).boundingBox();

        await page.mouse.move(target.x + target.width / 2, target.y + target.height / 2, { steps: 6 });
        await page.mouse.up();
    };

    await drag(11);
    expect(savedTile(12)).toBeUndefined();

    await drag(17);
    await expect.poll(() => savedTile(12)).toMatchObject({ type: 'LADDER', target_position: 17 });
});

test('places a snake by picking it up first, over a filled tile, and undoes it', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 8);
    await searchFor(page, 'Bury bones');
    await page.getByRole('option', { name: /Bury bones/ }).click();
    await save(page);
    await tile(page, 8).getByRole('button', { name: 'Edit tile 9' }).click();
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Task' })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('dialog').getByRole('button', { name: 'Snake' }).click();
    await expect(page.getByText('Choose a lower tile for the snake')).toBeVisible();
    await open(page, 3);

    await expect.poll(() => savedTile(8)).toMatchObject({ type: 'SNAKE', target_position: 3, title_override: null });

    await page.getByRole('button', { name: 'Undo' }).click();
    await expect.poll(() => savedTile(8)).toMatchObject({ type: 'NORMAL', title_override: 'Bury bones' });
});

test('a click on another tile opens that one', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 5);
    await expect(page.getByRole('dialog', { name: 'Tile 6' })).toBeVisible();
    await open(page, 8);
    await expect(page.getByRole('dialog', { name: 'Tile 9' })).toBeVisible();
});

test('asks before leaving a change that is not saved', async ({ as }) => {
    const page = await visit(as, BOARD);
    const question = page.getByRole('dialog', { name: 'Unsaved changes' });

    await open(page, 5);
    await searchFor(page, 'Bury bones');
    await page.getByRole('option', { name: /Bury bones/ }).click();
    expect(savedTile(5)).toBeUndefined();

    await open(page, 8);
    await question.getByRole('button', { name: 'Keep editing' }).click();
    await expect(question).toHaveCount(0);
    await expect(page.getByRole('dialog', { name: 'Tile 6' })).toContainText('Bury bones');

    await open(page, 8);
    await question.getByRole('button', { name: 'Discard' }).click();
    await expect(page.getByRole('dialog', { name: 'Tile 9' })).toBeVisible();
    expect(savedTile(5)).toBeUndefined();

    await open(page, 5);
    await searchFor(page, 'Bury bones');
    await page.getByRole('option', { name: /Bury bones/ }).click();
    await page.keyboard.press('Escape');
    await question.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect.poll(() => savedTile(5)).toMatchObject({ title_override: 'Bury bones' });
});

test('offers no snake or ladder on the first tile', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 0);
    await expect(page.getByRole('dialog', { name: 'Tile 1' })).toBeVisible();
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Snake' })).toHaveCount(0);
});

test('fills a bingo square, with the rest of the fields one click away', async ({ as }) => {
    const page = await visit(as, CARD);

    await open(page, 4);
    await searchFor(page, 'Kill a cow');
    await page.getByRole('option', { name: /Kill a cow/ }).click();
    await page.getByRole('button', { name: 'All options' }).click();
    await page.getByLabel('Points').fill('5');
    await save(page);

    await expect(tile(page, 4)).toContainText('Kill a cow');
    await expect.poll(() => query(
        'SELECT title_override, points FROM bingo_squares WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)',
        [eventId(CARD)],
    )[0]).toMatchObject({ title_override: 'Kill a cow', points: 5 });
});

test('leaves the board as it was for a host outside the beta', async ({ as }) => {
    const page = await visit(as, BOARD, 'owner');

    await open(page, 5);
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 375, height: 740 } });

    test('shows where a ladder will go before placing it', async ({ as }) => {
        const page = await visit(as, BOARD);

        await open(page, 8);
        await page.getByRole('dialog').getByRole('button', { name: 'Ladder' }).click();

        const place = page.getByRole('button', { name: 'Place ladder' });

        await expect(place).toBeDisabled();
        await open(page, 15);
        await expect(page.getByText('Ladder from 9 to 16')).toBeVisible();
        await open(page, 20);
        await expect(page.getByText('Ladder from 9 to 21')).toBeVisible();
        expect(savedTile(8)).toBeUndefined();

        await place.click();
        await expect.poll(() => savedTile(8)).toMatchObject({ type: 'LADDER', target_position: 20 });
    });

    test('a tap on a filled tile shows its details, not another editor', async ({ as }) => {
        const page = await visit(as, BOARD);

        await open(page, 8);
        await searchFor(page, 'Bury bones');
        await page.getByRole('option', { name: /Bury bones/ }).click();
        await save(page);
        await open(page, 15);
        await expect(page.getByRole('dialog', { name: 'Tile 16' })).toBeVisible();
        await open(page, 8);
        await expect(page.getByRole('dialog', { name: 'Bury bones' })).toBeVisible();
        await expect(page.getByRole('dialog', { name: 'Tile 16' })).toHaveCount(0);
    });

    test('edits a filled tile from its details', async ({ as }) => {
        const page = await visit(as, BOARD);

        await open(page, 8);
        await searchFor(page, 'Bury bones');
        await page.getByRole('option', { name: /Bury bones/ }).click();
        await save(page);

        await open(page, 8);
        await page.getByRole('dialog', { name: 'Bury bones' }).getByRole('button', { name: 'Edit' }).click();
        await expect(page.getByRole('dialog', { name: 'Tile 9' })).toBeVisible();
    });

    test('edits a filled square from its details', async ({ as }) => {
        const page = await visit(as, CARD);

        await open(page, 4);
        await searchFor(page, 'Bury bones');
        await page.getByRole('option', { name: /Bury bones/ }).click();
        await save(page);

        await open(page, 4);
        await page.getByRole('dialog', { name: 'Bury bones' }).getByRole('button', { name: 'Edit' }).click();
        await expect(page.getByRole('dialog', { name: 'Square 5' })).toBeVisible();
    });
});
