import { test, expect, hydrated } from './fixtures.js';
import { eventId, query, run } from './support/db.js';
import { BOARD, CARD, editAnyway, reset, savedTile, searchFor, tile, visit } from './support/quickFill.js';

/**
 * Filling tiles with a finger. Real touches rather than clicks: a finger
 * scrolls, covers what it points at and never hovers, and that is where this
 * went wrong before.
 */
test.use({ viewport: { width: 375, height: 740 }, hasTouch: true, isMobile: true });

test.beforeEach(reset);
test.afterEach(reset);

const tap = (page, position) => tile(page, position).getByRole('button').first().tap();
const sheet = (page, name) => page.getByRole('dialog', { name, exact: true });
const button = (page, name) => page.getByRole('button', { name, exact: true });
const kind = (page, name) => page.getByRole('group', { name: 'Tile type' }).getByRole('button', { name });

async function write(page, text) {
    await searchFor(page, text);
    await page.getByRole('option', { name: new RegExp(text) }).tap();
}

/** A finger that goes down on the first point, passes the others and lets go. */
async function finger(page, points) {
    const client = await page.context().newCDPSession(page);
    const touch = (type, touchPoints) => client.send('Input.dispatchTouchEvent', { type, touchPoints });

    await touch('touchStart', [points[0]]);

    for (let i = 1; i < points.length; i++) {
        const [from, to] = [points[i - 1], points[i]];

        for (let step = 1; step <= 8; step++) {
            await touch('touchMove', [{ x: from.x + ((to.x - from.x) * step) / 8, y: from.y + ((to.y - from.y) * step) / 8 }]);
            await page.waitForTimeout(16);
        }
    }

    await touch('touchEnd', []);
    // Chromium drops a tap that comes while the page is still gliding.
    await page.waitForTimeout(700);
}

const middle = async (locator) => {
    const box = await locator.boundingBox();

    return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
};

test('a host fills a board: task, next tile, ladder, and turns the ladder back into a task', async ({ as }) => {
    const page = await visit(as, BOARD);

    await tap(page, 6);
    await expect(sheet(page, 'Tile 7')).toBeVisible();
    await expect(kind(page, 'Task')).toHaveAttribute('aria-pressed', 'true');
    // A focused field would bring the keyboard up over the board.
    await expect(page.getByRole('combobox')).not.toBeFocused();

    await write(page, 'Bury bones');
    await button(page, 'Save and next').tap();
    await expect(sheet(page, 'Tile 8')).toBeVisible();
    await expect.poll(() => savedTile(6)).toMatchObject({ type: 'NORMAL', title_override: 'Bury bones' });

    await kind(page, 'Ladder').tap();
    await expect(page.getByText('Tap the tile the ladder goes up to')).toBeVisible();
    await expect(sheet(page, 'Tile 8')).not.toBeInViewport();
    await tap(page, 17);
    await expect(page.getByText('Ladder from 8 to 18')).toBeVisible();
    await button(page, 'Place ladder').tap();
    await expect.poll(() => savedTile(7)).toMatchObject({ type: 'LADDER', target_position: 17 });
    await expect(page.getByRole('dialog')).toHaveCount(0);

    await tap(page, 7);
    await expect(sheet(page, 'Tile 8').getByText('Landing here is a ladder up to tile 18.')).toBeVisible();
    await button(page, 'Edit').tap();
    await expect(kind(page, 'Ladder')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByText('Ladder to 18')).toBeVisible();

    await kind(page, 'Task').tap();
    await write(page, 'Kill a cow');
    await button(page, 'Save').tap();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect.poll(() => savedTile(7)).toMatchObject({ type: 'NORMAL', target_position: null, title_override: 'Kill a cow' });

    await page.reload();
    await hydrated(page);
    await tap(page, 7);
    await expect(sheet(page, 'Kill a cow')).toBeVisible();
});

test('looking at tasks leaves a snake alone', async ({ as }) => {
    run(
        `INSERT INTO tiles (id, board_id, position, type, target_position, min_quantity, required_count, created_at, updated_at)
         VALUES ('e2e-snake', (SELECT id FROM boards WHERE event_id = ?), 12, 'SNAKE', 3, 1, 1, datetime('now'), datetime('now'))`,
        [eventId(BOARD)],
    );

    const page = await visit(as, BOARD);

    await tap(page, 12);
    await button(page, 'Edit').tap();
    await kind(page, 'Task').tap();
    await kind(page, 'Snake').tap();
    await expect(page.getByText('Snake to 4')).toBeVisible();
    await expect(button(page, 'Save')).toHaveCount(0);

    await button(page, 'Pick another tile').tap();
    await tap(page, 5);
    await button(page, 'Place snake').tap();
    await expect.poll(() => savedTile(12)).toMatchObject({ type: 'SNAKE', target_position: 5 });
});

test('one tap opens another tile, also after the question about unsaved changes', async ({ as }) => {
    const page = await visit(as, BOARD);

    await tap(page, 16);
    await expect(sheet(page, 'Tile 17')).toBeVisible();
    await tap(page, 18);
    await expect(sheet(page, 'Tile 19')).toBeVisible();

    await write(page, 'Bury bones');
    await tap(page, 16);
    await expect(sheet(page, 'Unsaved changes')).toBeVisible();
    await sheet(page, 'Unsaved changes').getByRole('button', { name: 'Save' }).tap();
    await expect(sheet(page, 'Tile 17')).toBeVisible();
    await expect.poll(() => savedTile(18)).toMatchObject({ title_override: 'Bury bones' });

    // A filled one answers with its details first.
    await tap(page, 18);
    await expect(sheet(page, 'Bury bones')).toBeVisible();
    await expect(sheet(page, 'Tile 17')).toHaveCount(0);
});

test('a double tap on Save and next moves on one tile', async ({ as }) => {
    const page = await visit(as, BOARD);

    await tap(page, 6);
    await write(page, 'Bury bones');

    const at = await middle(button(page, 'Save and next'));

    await page.touchscreen.tap(at.x, at.y);
    await page.waitForTimeout(60);
    await page.touchscreen.tap(at.x, at.y);

    await expect.poll(() => savedTile(6)).toMatchObject({ title_override: 'Bury bones' });
    await page.waitForTimeout(500);
    await expect(sheet(page, 'Tile 8')).toBeVisible();
});

test('a link that was tapped is followed once unsaved changes are dealt with', async ({ as }) => {
    const page = await visit(as, BOARD);

    await tap(page, 6);
    await write(page, 'Bury bones');
    await page.locator('header a').first().tap();
    await sheet(page, 'Unsaved changes').getByRole('button', { name: 'Keep editing' }).tap();
    await expect(sheet(page, 'Unsaved changes')).toHaveCount(0);
    await expect(sheet(page, 'Tile 7').getByLabel('Title')).toHaveValue('Bury bones');

    await page.locator('header a').first().tap();
    await sheet(page, 'Unsaved changes').getByRole('button', { name: 'Save' }).tap();
    await page.waitForURL((url) => !url.pathname.startsWith('/events/'));
    await expect.poll(() => savedTile(6)).toMatchObject({ title_override: 'Bury bones' });
});

test('scrolling with a finger is not leaving', async ({ as }) => {
    const page = await visit(as, BOARD);
    const swipe = async () => {
        const before = await page.evaluate(() => window.scrollY);

        await finger(page, [{ x: 180, y: 260 }, { x: 180, y: 160 }]);
        await expect.poll(() => page.evaluate(() => window.scrollY)).not.toBe(before);
    };

    await tap(page, 16);
    await write(page, 'Bury bones');
    await swipe();
    await expect(sheet(page, 'Unsaved changes')).toHaveCount(0);
    await expect(sheet(page, 'Tile 17').getByLabel('Title')).toHaveValue('Bury bones');

    await kind(page, 'Snake').tap();
    await expect(page.getByText('Tap the tile the snake goes down to')).toBeVisible();
    await swipe();
    await expect(page.getByText('Tap the tile the snake goes down to')).toBeVisible();
    await button(page, 'Cancel').tap();
    await expect(sheet(page, 'Tile 17')).toBeInViewport();
    await expect(sheet(page, 'Tile 17').getByLabel('Title')).toHaveValue('Bury bones');
});

test('a ladder dragged with a finger waits for a confirm', async ({ as }) => {
    const page = await visit(as, BOARD);

    await tap(page, 11);
    await expect(sheet(page, 'Tile 12')).toBeVisible();
    // The sheet slides in; its buttons are not where they will be until it has.
    await page.waitForTimeout(400);
    await finger(page, [await middle(kind(page, 'Ladder')), await middle(tile(page, 17))]);

    await expect(page.getByText('Ladder from 12 to 18')).toBeVisible();
    expect(savedTile(11)).toBeUndefined();
    await button(page, 'Place ladder').tap();
    await expect.poll(() => savedTile(11)).toMatchObject({ type: 'LADDER', target_position: 17 });
});

test('details close with a swipe down', async ({ as }) => {
    run('UPDATE bingo_squares SET title_override = ? WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)', ['Bury bones', eventId(CARD)]);

    const page = await visit(as, CARD);

    await tap(page, 4);
    await expect(sheet(page, 'Bury bones')).toBeVisible();
    await page.waitForTimeout(700);

    const title = await middle(sheet(page, 'Bury bones').getByRole('heading', { name: 'Bury bones' }));

    await finger(page, [title, { x: title.x, y: 735 }]);
    await expect(sheet(page, 'Bury bones')).toHaveCount(0);
});

test('only someone who may edit gets Edit in the details', async ({ as }) => {
    run('UPDATE bingo_squares SET title_override = ? WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)', ['Bury bones', eventId(CARD)]);

    const member = await visit(as, CARD, 'member');

    await member.getByRole('button', { name: 'Join event' }).first().tap();
    await expect(member.getByRole('button', { name: 'Join event' })).toHaveCount(0);
    await tap(member, 4);
    await expect(sheet(member, 'Bury bones')).toBeVisible();
    await expect(button(member, 'Edit')).toHaveCount(0);

    const cohost = await visit(as, CARD, 'owner');

    await tap(cohost, 4);
    await button(cohost, 'Edit').tap();
    await expect(sheet(cohost, 'Square 5').getByLabel('Title')).toHaveValue('Bury bones');
});

test('a wiki result becomes the task', async ({ as }) => {
    const page = await visit(as, CARD);
    const task = 'e2e00000-0000-4000-8000-000000000001';

    run("INSERT OR IGNORE INTO tasks (id, title, created_at, updated_at) VALUES (?, 'Zulrah', datetime('now'), datetime('now'))", [task]);

    try {
        await page.route('**/wiki/search*', (route) => route.fulfill({ json: { results: [{ page_id: 1, title: 'Zulrah', icon_url: null }] } }));
        await page.route('**/wiki/tasks', (route) => route.fulfill({ json: { task: { id: task, title: 'Zulrah', icon_url: null, wiki_url: null, wiki_kind: 'monster' } } }));

        await tap(page, 4);
        await searchFor(page, 'Zul');
        await page.getByRole('option', { name: 'Zulrah', exact: true }).tap();
        await expect(page.getByText('How many kills')).toBeVisible();
        await button(page, 'Save').tap();
        await expect.poll(() => query(
            'SELECT task_id FROM bingo_squares WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)',
            [eventId(CARD)],
        )[0].task_id).toBe(task);
    } finally {
        reset();
        run('DELETE FROM tasks WHERE id = ?', [task]);
    }
});

for (const width of [320, 375]) {
    test(`every state fits at ${width}px and has room for a thumb`, async ({ as }) => {
        const page = await visit(as, BOARD);

        await page.setViewportSize({ width, height: 640 });

        // The sheet leaves a strip of the board, which a person scrolls to.
        const reach = async (position) => {
            await page.waitForTimeout(400);
            await tile(page, position).evaluate((el) => window.scrollBy({ top: el.getBoundingClientRect().top - 90, behavior: 'instant' }));
            await tap(page, position);
        };
        const problems = [];
        const read = async (state) => {
            await page.waitForTimeout(600);
            problems.push(...await page.evaluate(([name, wide]) => {
                const found = [];
                const visible = [...document.querySelectorAll('[data-quick-fill], [role="dialog"]')]
                    .filter((el) => el.getBoundingClientRect().top < window.innerHeight - 1);

                if (!visible.length) found.push(`${name}: nothing open`);

                for (const el of visible) {
                    const box = el.getBoundingClientRect();

                    if (box.left < 0 || box.right > wide || box.bottom > window.innerHeight + 1 || box.top < 0) {
                        found.push(`${name}: sheet at ${[box.left, box.top, box.right, box.bottom].map(Math.round)}`);
                    }

                    for (const control of el.querySelectorAll('button:not([tabindex="-1"]), a[href]')) {
                        const at = control.getBoundingClientRect();
                        const label = control.ariaLabel || control.textContent.trim();

                        if (at.height && at.height < 43.5) found.push(`${name}: "${label}" is ${Math.round(at.height)}px tall`);
                        if (at.right > wide || at.left < 0) found.push(`${name}: "${label}" sticks out`);
                        if (control.scrollWidth > control.clientWidth + 1) found.push(`${name}: "${label}" is cut off`);
                    }
                }

                if (document.documentElement.scrollWidth > wide) found.push(`${name}: the page overflows`);

                return found;
            }, [state, width]));
        };

        await reach(7);
        await read('empty tile');
        await write(page, 'Bury a very long name for a task that will not fit on one line');
        await read('task');
        await reach(17);
        await read('unsaved');
        await button(page, 'Keep editing').tap();
        await kind(page, 'Ladder').tap();
        await read('picking');
        await reach(17);
        await read('picked');
        await button(page, 'Place ladder').tap();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await reach(7);
        await read('details');
        await button(page, 'Edit').tap();
        await read('ladder');
        await kind(page, 'Reroll').tap();
        await read('reroll');

        expect(problems).toEqual([]);
    });
}

test.describe('an admin on somebody else\'s bingo card', () => {
    const OTHERS = 'E2E Bingo';
    const restore = () => run(
        `UPDATE bingo_squares SET title_override = 'Square 5', task_id = NULL, points = 1
         WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)`,
        [eventId(OTHERS)],
    );

    test.beforeEach(restore);
    test.afterEach(restore);

    const savedTitle = () => query(
        'SELECT title_override FROM bingo_squares WHERE position = 4 AND bingo_card_id = (SELECT id FROM bingo_cards WHERE event_id = ?)',
        [eventId(OTHERS)],
    )[0].title_override;

    test('changes a filled square from its details', async ({ as }) => {
        const page = await visit(as, OTHERS);

        await tap(page, 4);
        await page.getByRole('dialog').getByRole('button', { name: 'Edit', exact: true }).tap();
        await editAnyway(page);
        await page.getByLabel('Title').fill('Kill two cows');
        await button(page, 'Save').tap();

        await expect(tile(page, 4)).toContainText('Kill two cows');
        await expect.poll(savedTitle).toBe('Kill two cows');
    });

    test('is not asked again for the next square, and Cancel changes nothing', async ({ as }) => {
        const page = await visit(as, OTHERS);
        const edit = async (position) => {
            await tap(page, position);
            await page.getByRole('dialog').getByRole('button', { name: 'Edit', exact: true }).tap();
        };

        await edit(4);
        await page.getByRole('dialog', { name: "This isn't your event" }).getByRole('button', { name: 'Cancel' }).tap();
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await edit(4);
        await editAnyway(page);
        await expect(sheet(page, 'Square 5')).toBeVisible();
        await page.getByRole('button', { name: 'Close', exact: true }).first().tap();
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await edit(5);
        await expect(sheet(page, 'Square 6')).toBeVisible();
    });

    test('a player gets no Edit, and a right click leaves the square alone', async ({ as }) => {
        const page = await visit(as, OTHERS, 'member');

        await tile(page, 4).getByRole('button').first().dispatchEvent('contextmenu');
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await tap(page, 4);
        await expect(page.getByRole('dialog')).toBeVisible();
        await expect(page.getByRole('dialog').getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0);
    });
});
