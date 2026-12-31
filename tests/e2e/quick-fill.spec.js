import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, query, removeE2eTasks, resetSettings, run } from './support/db.js';
import { BOARD, CARD, editAnyway, open, reset, save, savedTile, searchFor, tile, visit } from './support/quickFill.js';

/** Filling tiles from the board itself. */
test.beforeEach(reset);
test.afterEach(() => {
    reset();
    removeE2eTasks();
});

test('types through empty tiles without touching the mouse', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 5);

    const search = page.getByRole('combobox', { name: /Search the OSRS Wiki/ });

    await expect(search).toBeFocused();
    await page.keyboard.type('Kill a cow');
    await expect(page.getByRole('option', { name: /Kill a cow/ })).toBeVisible();
    await expect(page.getByRole('dialog').locator('.animate-spin')).toHaveCount(0);
    await page.keyboard.press('Enter');

    await expect(page.getByLabel('How many times')).toBeFocused();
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

test('makes a tile a reroll tile, and gives the task back when it was a mistake', async ({ as }) => {
    const page = await visit(as, BOARD);
    const kind = (name) => page.getByRole('group', { name: 'Tile type' }).getByRole('button', { name });

    await open(page, 6);
    await searchFor(page, 'Bury bones');
    await page.getByRole('option', { name: /Bury bones/ }).click();
    await kind('Reroll').click();
    await expect(page.getByText('Whoever lands here rolls again')).toBeVisible();
    await expect(page.getByRole('combobox')).toHaveCount(0);

    await kind('Task').click();
    await expect(page.getByLabel('Title')).toHaveValue('Bury bones');

    await kind('Reroll').click();
    await save(page);
    await expect.poll(() => savedTile(6)).toMatchObject({ type: 'REROLL', target_position: null, title_override: null });

    await tile(page, 6).getByRole('button', { name: 'Edit tile 7' }).click();
    await expect(kind('Reroll')).toHaveAttribute('aria-pressed', 'true');
    await page.keyboard.press('Escape');

    await open(page, 0);
    await expect(page.getByRole('dialog', { name: 'Tile 1' })).toBeVisible();
    await expect(kind('Reroll')).toHaveCount(0);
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
    await expect(page.getByRole('dialog', { name: 'Tile 6' }).getByLabel('Title')).toHaveValue('Bury bones');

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

test('fills a bingo square, with every field in sight', async ({ as }) => {
    const page = await visit(as, CARD);

    await open(page, 4);
    await searchFor(page, 'Kill a cow');
    await page.getByRole('option', { name: /Kill a cow/ }).click();

    // Nothing to unfold: whatever can be set is on screen, without scrolling.
    for (const label of ['Title', 'How many times', 'Minimum per drop', 'Points']) {
        await expect(page.getByRole('dialog').getByLabel(label)).toBeInViewport();
    }

    await page.getByLabel('Title').fill('Kill two cows');
    await page.getByLabel('How many times').fill('2');
    await page.getByLabel('Minimum per drop').fill('3');
    await page.getByLabel('Points').fill('5');
    await save(page);

    await expect(tile(page, 4)).toContainText('Kill two cows');
    await expect.poll(() => query(
        'SELECT title_override, required_count, min_quantity, points FROM bingo_squares WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)',
        [eventId(CARD)],
    )[0]).toMatchObject({ title_override: 'Kill two cows', required_count: 2, min_quantity: 3, points: 5 });
});

test('an item is a drop, or something to gather yourself', async ({ as }) => {
    const card = eventId(CARD);
    run(`INSERT INTO tasks (id, title, wiki_page_id, wiki_kind, created_at, updated_at)
         VALUES ('00000000-0000-4000-8000-00000000f15b', 'E2E Raw lobster', 987654, 'item', datetime(), datetime()) ON CONFLICT DO NOTHING`, []);
    run(`UPDATE bingo_squares SET task_id = '00000000-0000-4000-8000-00000000f15b'
         WHERE position = 5 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)`, [card]);

    const page = await visit(as, CARD);
    const panel = page.getByRole('dialog');

    await open(page, 5);
    await panel.getByRole('button', { name: 'Edit' }).click();
    await expect(panel.getByRole('button', { name: 'As a drop' })).toHaveAttribute('aria-pressed', 'true');
    await panel.getByRole('button', { name: 'Gather it yourself' }).click();
    await expect(panel.getByLabel('Minimum per drop')).toHaveCount(0);
    await panel.getByLabel('How many', { exact: true }).fill('50');
    await save(page);

    await expect.poll(() => query(
        'SELECT gathered, required_count FROM bingo_squares WHERE position = 5 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)',
        [card],
    )[0]).toMatchObject({ gathered: 1, required_count: 50 });

    await open(page, 5);
    await expect(panel.getByText('Gather or make 50 of these yourself.')).toBeVisible();
});

test('every host has it, unless the site turned it off', async ({ as }) => {
    const page = await visit(as, BOARD, 'owner');

    await open(page, 5);
    await expect(page.getByRole('dialog', { name: 'Tile 6' })).toBeVisible();

    try {
        run(`INSERT INTO settings (key, value, created_at, updated_at) VALUES ('quick_fill_mode', '"off"', datetime('now'), datetime('now'))`);
        clearThrottles();

        await page.reload();
        await hydrated(page);
        await open(page, 5);
        await expect(page.getByRole('dialog')).toHaveCount(0);
    } finally {
        resetSettings();
    }
});

test('ideas fill a tile with one click, and Other ideas shows the next ones', async ({ as }) => {
    for (let i = 0; i < 18; i++) {
        run(
            "INSERT INTO tasks (id, title, icon_url, default_count, created_at, updated_at) VALUES (?, ?, '/favicon-48x48.png', 200, datetime('now'), datetime('now'))",
            [`e2e00000-0000-4000-8000-0000000001${String(i).padStart(2, '0')}`, `E2E idea ${i}`],
        );
    }

    try {
        const page = await visit(as, BOARD);
        const ideas = page.getByRole('dialog').getByRole('button', { name: /^E2E idea/ });

        await open(page, 5);
        await expect(ideas).toHaveCount(6);

        for (let i = 0; i < 4; i++) {
            const shown = await ideas.allTextContents();

            await page.getByRole('button', { name: 'Other ideas' }).click();
            await expect.poll(() => ideas.allTextContents()).not.toEqual(shown);
            await expect(ideas).toHaveCount(6);
        }

        const title = (await ideas.first().textContent()).trim();

        await ideas.first().click();
        await expect(page.getByRole('dialog').getByLabel('Title')).toHaveValue(title);
        await expect(page.getByRole('dialog').getByLabel('How many times')).toHaveValue('200');
        await save(page);
        await expect(tile(page, 5)).toContainText(title);
        await expect(tile(page, 5)).toContainText('0 / 200');
    } finally {
        reset();
        removeE2eTasks();
    }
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

test('puts the tile back when the server refuses the save', async ({ as }) => {
    const page = await visit(as, BOARD);

    page.watcher.allow(500, /\/tiles$/);
    page.watcher.allowConsole(/saving position 5 failed/);
    await page.route('**/tiles', (route) => (route.request().method() === 'POST' ? route.fulfill({ status: 500, json: {} }) : route.fallback()));

    await open(page, 5);
    await searchFor(page, 'Bury bones');
    await page.getByRole('option', { name: /Bury bones/ }).click();
    await save(page);

    await expect(page.getByText('Tile 6 could not be saved', { exact: true })).toBeVisible();
    await expect(tile(page, 5)).not.toContainText('Bury bones');
    expect(savedTile(5)).toBeUndefined();
});

test('clears a tile, and brings it back with Undo', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 5);
    await searchFor(page, 'Bury bones');
    await page.getByRole('option', { name: /Bury bones/ }).click();
    await save(page);

    await tile(page, 5).getByRole('button', { name: 'Edit tile 6' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Clear' }).click();
    await save(page);
    await expect.poll(() => savedTile(5)?.title_override ?? null).toBeNull();

    await page.getByRole('button', { name: 'Undo' }).click();
    await expect.poll(() => savedTile(5)?.title_override).toBe('Bury bones');
});

test('makes a square free and back, and edits it with one click', async ({ as }) => {
    const page = await visit(as, CARD);
    const isFree = () => query(
        'SELECT is_wildcard FROM bingo_squares WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)',
        [eventId(CARD)],
    )[0].is_wildcard;

    await open(page, 4);
    await page.getByRole('dialog').getByRole('switch').click();
    await save(page);
    await expect.poll(isFree).toBe(1);

    await open(page, 4);
    await expect(page.getByRole('dialog', { name: 'Square 5' }).getByRole('switch')).toBeChecked();
    await page.getByRole('dialog').getByRole('switch').click();
    await save(page);
    await expect.poll(isFree).toBe(0);
});

test('a title of your own replaces the one of the task, and an emptied field brings it back', async ({ as }) => {
    const task = 'e2e00000-0000-4000-8000-000000000002';

    run("INSERT OR IGNORE INTO tasks (id, title, created_at, updated_at) VALUES (?, 'Kill Vorkath', datetime('now'), datetime('now'))", [task]);
    run(
        `INSERT INTO tiles (id, board_id, position, type, task_id, min_quantity, required_count, created_at, updated_at)
         VALUES ('e2e-titled', (SELECT id FROM boards WHERE event_id = ?), 5, 'NORMAL', ?, 1, 1, datetime('now'), datetime('now'))`,
        [eventId(BOARD), task],
    );

    const page = await visit(as, BOARD);
    const title = page.getByRole('dialog').getByLabel('Title');

    await tile(page, 5).getByRole('button', { name: 'Edit tile 6' }).click();
    await expect(title).toHaveValue('Kill Vorkath');
    await title.fill('Something of our own');
    await save(page);
    await expect.poll(() => savedTile(5)).toMatchObject({ title_override: 'Something of our own' });

    await tile(page, 5).getByRole('button', { name: 'Edit tile 6' }).click();
    await title.fill('');
    await expect(title).toHaveValue('');
    await title.blur();
    await expect(title).toHaveValue('Kill Vorkath');
    await save(page);
    await expect.poll(() => savedTile(5)).toMatchObject({ title_override: null });

    reset();
    run('DELETE FROM tasks WHERE id = ?', [task]);
});

test('a right click edits a filled square, also for an admin on somebody else\'s card', async ({ as }) => {
    for (const seat of ['owner', 'admin']) {
        const page = await visit(as, 'E2E Bingo', seat);

        await tile(page, 4).getByRole('button').first().click({ button: 'right' });
        if (seat === 'admin') await editAnyway(page);
        await expect(page.getByRole('dialog', { name: 'Square 5' }).getByLabel('Title')).toHaveValue('Square 5');
    }
});

test('the selected tile beside the board has Edit for a host', async ({ as }) => {
    const page = await visit(as, BOARD);

    await open(page, 5);
    await searchFor(page, 'Kill a cow');
    await page.getByRole('option', { name: /Kill a cow/ }).click();
    await save(page);

    await open(page, 5);
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByRole('dialog', { name: 'Tile 6' }).getByLabel('Title')).toHaveValue('Kill a cow');
});

test.describe('an admin on somebody else\'s board', () => {
    const LADDER = 'E2E Ladder';
    const where = 'position = 5 AND board_id = (SELECT id FROM boards WHERE event_id = ?)';
    const restore = () => run(`UPDATE tiles SET title_override = 'Tile 6', type = 'NORMAL', target_position = NULL WHERE ${where}`, [eventId(LADDER)]);

    test.beforeEach(restore);
    test.afterEach(restore);

    test('changes a tile after the warning, from the menu and from its details', async ({ as }) => {
        const page = await visit(as, LADDER);

        await tile(page, 5).getByRole('button').first().click({ button: 'right' });
        await page.getByRole('menuitem', { name: 'Edit this tile' }).click();
        await editAnyway(page);
        await page.getByRole('dialog', { name: 'Tile 6' }).getByLabel('Title').fill('Kill two cows');
        await save(page);
        await expect(tile(page, 5)).toContainText('Kill two cows');
        await expect.poll(() => query(`SELECT title_override FROM tiles WHERE ${where}`, [eventId(LADDER)])[0].title_override).toBe('Kill two cows');

        await open(page, 5);
        await page.getByRole('button', { name: 'Edit', exact: true }).click();
        await expect(page.getByRole('dialog', { name: 'Tile 6' }).getByLabel('Title')).toHaveValue('Kill two cows');
    });

    test('a player gets neither the menu row nor Edit', async ({ as }) => {
        const page = await visit(as, LADDER, 'member');

        // Past what play.spec.js can roll: the tile you stand on has no "Selected tile" card.
        await open(page, 20);
        await expect(page.getByText('Selected tile')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0);
        await tile(page, 21).getByRole('button').first().click({ button: 'right' });
        await expect(page.getByRole('menuitem', { name: 'Show tile details' })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: 'Edit this tile' })).toHaveCount(0);
    });
});

test.describe('an event that has ended', () => {
    const ENDED = ['E2E Ladder', 'E2E Bingo'];
    const close = (at) => ENDED.forEach((title) => run(`UPDATE events SET closed_at = ${at} WHERE id = ?`, [eventId(title)]));

    test.beforeEach(() => close("datetime('now')"));
    test.afterEach(() => close('NULL'));

    test('can be read but not changed, by its host and by an admin', async ({ as }) => {
        for (const title of ENDED) {
            for (const seat of ['owner', 'admin']) {
                const page = await visit(as, title, seat);

                await tile(page, 5).getByRole('button').first().click({ button: 'right' });
                await expect(page.getByRole('menuitem', { name: 'Edit this tile' })).toHaveCount(0);
                await expect(page.getByRole('dialog')).toHaveCount(0);
                await page.keyboard.press('Escape');
                await expect(page.getByRole('button', { name: /^Edit/ })).toHaveCount(0);

                if (seat === 'admin') continue;

                await page.getByRole('button', { name: 'Manage' }).click();
                await page.getByRole('menuitem', { name: 'Tile list' }).click();
                const list = page.getByRole('dialog', { name: 'Tile list' });
                await expect(list).toContainText('This event has ended, so its tasks can\'t be changed.');
                await expect(list.getByRole('button', { name: /6/ }).first()).toBeDisabled();
                await expect(list.getByRole('button', { name: /Roll|Fill/ })).toHaveCount(0);
            }
        }
    });
});
