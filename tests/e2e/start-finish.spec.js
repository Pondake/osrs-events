import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, query, run, user } from './support/db.js';
import { PHP_WORKERS } from './support/env.js';

/** The first and last tile of a board nobody gave a task: Start and Finish. */
const BOARD = 'E2E Empty board';

const boardId = () => query('SELECT id FROM boards WHERE event_id = ?', [eventId(BOARD)])[0].id;

const reset = () => {
    run('DELETE FROM event_finishes WHERE event_id = ?', [eventId(BOARD)]);
    run('DELETE FROM player_boards WHERE board_id = ?', [boardId()]);
    run('DELETE FROM event_participants WHERE event_id = ?', [eventId(BOARD)]);
    run('DELETE FROM tiles WHERE board_id = ?', [boardId()]);
    run('UPDATE boards SET requires_approval = 1 WHERE id = ?', [boardId()]);
    clearThrottles();
};

test.beforeEach(reset);
test.afterEach(reset);

const tile = (page, position) => page.locator(`[data-tile-position="${position}"]`);

const giveTask = (position, title) =>
    run("INSERT INTO tiles (id, board_id, position, type, title_override) VALUES (?, ?, ?, 'NORMAL', ?)", [crypto.randomUUID(), boardId(), position, title]);

/** The member seat, joined and standing on a tile. */
function standOn(position) {
    const member = user('e2e_member').id;

    run('INSERT INTO event_participants (id, event_id, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [
        crypto.randomUUID(), eventId(BOARD), member, '2026-01-01 00:00:00', '2026-01-01 00:00:00',
    ]);
    run('INSERT INTO player_boards (id, user_id, board_id, current_position) VALUES (?, ?, ?, ?)', [crypto.randomUUID(), member, boardId(), position]);
}

const finishes = () => query('SELECT id FROM event_finishes WHERE event_id = ?', [eventId(BOARD)]).length;

/** How often confetti went off, and whether a piece was still walking when it did. */
const cheers = (page) => page.evaluate(() => window.cheers);

async function visit(as, seat) {
    const page = await as(seat);

    await page.addInitScript(() => {
        window.cheers = [];
        new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => {
            if (node.dataset?.celebration !== undefined) window.cheers.push(document.querySelector('.board-walker') ? 'walking' : 'home');
        }))).observe(document, { childList: true, subtree: true });
    });
    await page.goto(`/events/${eventId(BOARD)}`);
    await hydrated(page);

    return page;
}

test('a player rolls straight from Start', async ({ as }) => {
    const page = await visit(as, 'member');

    await expect(tile(page, 0)).toContainText('Start');
    await expect(tile(page, 24)).toContainText('Finish');

    await page.getByRole('button', { name: 'Join event' }).first().click();
    await page.getByRole('button', { name: 'Click to roll' }).click();

    await expect.poll(() => query('SELECT current_position FROM player_boards WHERE board_id = ?', [boardId()])[0]?.current_position ?? 0)
        .toBeGreaterThan(0);
});

test('rolling onto Finish ends the run once the piece is home', async ({ as }) => {
    standOn(23);

    const page = await visit(as, 'member');

    await page.getByRole('button', { name: 'Click to roll' }).click();

    const banner = page.locator('.winner-card');

    await expect(page.locator('.board-walker')).toBeVisible();
    await expect(banner).toHaveCount(0);

    await expect(banner).toBeInViewport();
    await expect(banner).toContainText('Member');
    await expect(banner.getByText('You', { exact: true })).toBeVisible();
    await expect(page.locator('.board-walker')).toHaveCount(0);
    await expect(page.getByRole('dialog')).toHaveCount(0);
    expect(await cheers(page)).toEqual(['home']);
});

test('a first tile with a task holds the die until the task is done', async ({ as }) => {
    run('UPDATE boards SET requires_approval = 0 WHERE id = ?', [boardId()]);
    giveTask(0, 'Kill a chicken');

    const page = await visit(as, 'member');

    await expect(tile(page, 0)).not.toContainText('Start');
    await page.getByRole('button', { name: 'Join event' }).first().click();

    await expect(page.getByRole('button', { name: 'Mark as complete' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Click to roll' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Mark as complete' }).click();
    await page.getByRole('button', { name: 'Click to roll' }).click();

    await expect.poll(() => query('SELECT current_position FROM player_boards WHERE board_id = ?', [boardId()])[0].current_position)
        .toBeGreaterThan(0);
    expect(await cheers(page)).toEqual([]);
});

test('a last tile with a task is only celebrated once the task is done', async ({ as }) => {
    run('UPDATE boards SET requires_approval = 0 WHERE id = ?', [boardId()]);
    giveTask(24, 'Kill Zuk');
    standOn(23);

    const page = await visit(as, 'member');

    await page.getByRole('button', { name: 'Click to roll' }).click();
    await expect(page.locator('.board-walker')).toBeVisible();
    await expect(page.locator('.board-walker')).toHaveCount(0);

    const done = page.getByRole('button', { name: 'Mark as complete' });

    await expect(done).toBeVisible();
    await page.waitForTimeout(1500);
    expect(await cheers(page)).toEqual([]);
    expect(finishes()).toBe(0);
    await expect(page.locator('.winner-card')).toHaveCount(0);

    await done.click();

    await expect(page.locator('.winner-card')).toBeInViewport();
    expect(await cheers(page)).toEqual(['home']);
});

test.describe('with a host who reviews', () => {
    test.use({ stream: 'live' });
    test.skip(PHP_WORKERS < 2, 'needs a server that answers several requests at once (E2E_PHP_WORKERS=4 on Windows)');

    test('a last tile with a task is only celebrated once the claim is approved', async ({ as }) => {
        giveTask(24, 'Kill Zuk');
        standOn(23);

        const player = await visit(as, 'member');

        await player.getByRole('button', { name: 'Click to roll' }).click();
        await player.getByRole('button', { name: 'Mark as complete' }).click();
        await player.getByLabel('Screenshot link').fill('https://i.imgur.com/e2e.png');
        await player.getByRole('button', { name: 'Submit claim' }).click();
        await expect(player.getByText('Claim submitted for review').first()).toBeVisible();

        const host = await visit(as, 'admin');

        await host.getByRole('link', { name: 'Review claims' }).click();
        await host.getByRole('button', { name: /^Review the open claims of/ }).click();
        await expect(host.getByRole('dialog').getByRole('button', { name: 'Approve' })).toBeVisible();
        expect(await cheers(player)).toEqual([]);
        await expect(player.locator('.winner-card')).toHaveCount(0);

        await host.getByRole('dialog').getByRole('button', { name: 'Approve' }).first().click();

        await expect(player.locator('.winner-card')).toBeVisible({ timeout: 20_000 });
        await expect.poll(() => cheers(player)).toEqual(['home']);
        expect(await cheers(host)).toEqual([]);
    });
});

test('a host sees what an open Finish does, and can still give it a task', async ({ as }) => {
    const page = await visit(as, 'admin');

    await page.route('**/wiki/search*', (route) => route.fulfill({ json: { results: [] } }));
    await tile(page, 24).getByRole('button').first().click();

    const panel = page.getByRole('dialog');

    await expect(panel).toContainText('Whoever reaches Finish is done');
    await panel.getByRole('combobox').fill('Kill Zuk');
    await panel.getByRole('option', { name: /Kill Zuk/ }).click();
    await panel.getByRole('button', { name: 'Save', exact: true }).click();

    await expect(tile(page, 24)).toContainText('Kill Zuk');
    await expect(tile(page, 24)).not.toContainText('Finish');
});
