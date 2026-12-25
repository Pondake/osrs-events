import { test, expect, hydrated } from './fixtures.js';
import { ORIGIN, PHP_WORKERS } from './support/env.js';
import { createHash, randomUUID } from 'node:crypto';
import { clearThrottles, eventId, query, resetBattle, resetEvent, run, user } from './support/db.js';

/**
 * The live channel as it really is: an open event page, one PHP worker held
 * for it, and somebody else acting on the same event. Every other spec answers
 * the channel with an empty stream (see fixtures.js), so none of them can see
 * a card that stops following what other people do, or an indicator that says
 * "live" about a connection that is not.
 *
 * Its own event ("E2E Stream") that no other spec plays, so what a viewer sees
 * change here is always this spec's doing.
 *
 * Needs a server that answers more than one request at a time: on Linux that
 * is PHP's own workers, on Windows E2E_PHP_WORKERS=4 (see support/env.js).
 */
const EVENT = 'E2E Stream';

test.use({ stream: 'live' });
test.skip(PHP_WORKERS < 2, 'needs a server that answers several requests at once (E2E_PHP_WORKERS=4 on Windows)');

test.beforeEach(() => {
    clearThrottles();
    resetEvent(EVENT);
});

async function open(page, title = EVENT) {
    await page.goto(`/events/${eventId(title)}`);
    await hydrated(page);
}

test('an open card follows what another player does, without a reload', async ({ page, as }) => {
    const player = await as('member');

    await open(page);

    // Connected, and saying so — not the stub's "reconnecting" after six seconds.
    await expect(page.locator('[title="Updating live"]').first()).toBeVisible();
    await expect(page.getByText('Nobody has marked a square yet.')).toBeVisible();

    // The same document all the way through: what changes is the data, not the page.
    await page.evaluate(() => (window.__sameDocument = true));

    await open(player);
    await player.getByRole('button', { name: 'Square 1', exact: true }).click();
    await player.getByRole('dialog').getByRole('button', { name: 'Mark as done' }).click();
    await expect(player.getByText('Square marked').first()).toBeVisible();

    // The channel polls every few seconds; the viewer sees it without asking.
    await expect(page.getByText('1 pt', { exact: true })).toBeVisible({ timeout: 20_000 });
    await expect(page.getByText('Nobody has marked a square yet.')).toHaveCount(0);

    // And the other way: taking it back reaches the viewer too.
    await player.getByRole('button', { name: 'Open your claim for this square' }).click();
    await player.getByRole('dialog').getByRole('button', { name: 'Withdraw claim' }).click();
    await expect(player.getByText('Square cleared').first()).toBeVisible();

    await expect(page.getByText('Nobody has marked a square yet.')).toBeVisible({ timeout: 20_000 });

    expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
    await expect(page.getByText('Reconnecting…')).toHaveCount(0);
});

test('a square dialog left open says who has it once another tab claims it', async ({ as }) => {
    const watching = await as('member');
    const claiming = await as('member');

    await open(watching);
    await expect(watching.locator('[title="Updating live"]').first()).toBeVisible();
    await watching.getByRole('button', { name: 'Square 1', exact: true }).click();
    const dialog = watching.getByRole('dialog');
    await expect(dialog.getByText('Nobody has claimed this yet.')).toBeVisible();

    await open(claiming);
    await claiming.getByRole('button', { name: 'Square 1', exact: true }).click();
    await claiming.getByRole('dialog').getByRole('button', { name: 'Mark as done' }).click();
    await expect(claiming.getByText('Square marked').first()).toBeVisible();

    await expect(dialog.getByRole('button', { name: 'Withdraw claim' })).toBeVisible({ timeout: 20_000 });
    await expect(dialog.getByText('Nobody has claimed this yet.')).toHaveCount(0);
});

/**
 * Opens a page and waits for the channel's first message. That one is the
 * starting point, so a kill counted before it would not read as a change. PHP
 * sends the headers together with it.
 */
async function openConnected(page, title) {
    const connected = page.waitForResponse((response) => response.url().endsWith('/stream'));
    await open(page, title);
    await connected;
}

const KILL = 'E2E Counted demon';
const now = () => new Date().toISOString().slice(0, 19).replace('T', ' ');

/** Points a square or tile at a monster the plugin can report, five kills of it. */
function askForKills(table, targetId) {
    if (!query('SELECT id FROM tasks WHERE title = ?', [KILL]).length) {
        run('INSERT INTO tasks (id, title, wiki_page_id, created_at, updated_at) VALUES (?, ?, 990001, ?, ?)', [randomUUID(), KILL, now(), now()]);
    }

    run(`UPDATE ${table} SET required_count = 5, task_id = (SELECT id FROM tasks WHERE title = ?) WHERE id = ?`, [KILL, targetId]);
    run('DELETE FROM target_progress WHERE target_id = ?', [targetId]);
}

function askForNothing(table, targetId) {
    run(`UPDATE ${table} SET required_count = 1, task_id = NULL WHERE id = ?`, [targetId]);
    run('DELETE FROM target_progress WHERE target_id = ?', [targetId]);
    run('DELETE FROM tasks WHERE title = ?', [KILL]);
}

/** An account's plugin: reports a kill to the API the way the RuneLite plugin does. */
function plugin(seat) {
    const code = `ose_${randomUUID()}`;
    const account = user(`e2e_${seat}`);

    run('DELETE FROM plugin_tokens WHERE user_id = ?', [account.id]);
    run('INSERT INTO plugin_tokens (id, user_id, token_hash, hint, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)', [
        randomUUID(), account.id, createHash('sha256').update(code).digest('hex'), code.slice(-4), now(), now(),
    ]);

    return async (killCount) => {
        const response = await fetch(`${ORIGIN}/api/plugin/v1/completions`, {
            method: 'POST',
            headers: { Authorization: `Bearer ${code}`, Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({
                client_event_id: randomUUID(),
                kind: 'npc_kill',
                name: KILL,
                quantity: 1,
                rsn: account.osrs_username,
                occurred_at: new Date().toISOString(),
                context: { source: 'npc_kill', npc_name: KILL, kill_count: killCount },
            }),
        });

        expect(response.status, await response.clone().text()).toBe(201);

        return (await response.json()).progress.map((entry) => entry.done);
    };
}

/** Drops the account's code and reports again, so no other spec sees them. */
function forgetPlugin(seat) {
    const { id } = user(`e2e_${seat}`);

    run('DELETE FROM plugin_completions WHERE user_id = ?', [id]);
    run('DELETE FROM plugin_tokens WHERE user_id = ?', [id]);
}

test('a kill the plugin reports moves the number on an open board and in an open dialog', async ({ as }) => {
    const board = 'E2E Stream board';
    const [{ id: tileId }] = query('SELECT t.id FROM tiles t JOIN boards b ON b.id = t.board_id WHERE b.event_id = ? AND t.position = 1', [eventId(board)]);
    askForKills('tiles', tileId);
    const report = plugin('member');

    try {
        const page = await as('member');
        await openConnected(page, board);
        await expect(page.getByText('0 of 5 done.').first()).toBeVisible();
        await page.evaluate(() => (window.__sameDocument = true));

        expect(await report(204)).toEqual([1]);
        await expect(page.getByText('1 of 5 done.').first()).toBeVisible({ timeout: 20_000 });

        // On a phone the tile opens a dialog instead of the sidebar card.
        await page.setViewportSize({ width: 375, height: 800 });
        await page.locator('[data-tile-position="1"] button').first().click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByText('1 of 5 done.').first()).toBeVisible();

        expect(await report(205)).toEqual([2]);
        await expect(dialog.getByText('2 of 5 done.').first()).toBeVisible({ timeout: 20_000 });
        expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
    } finally {
        askForNothing('tiles', tileId);
        forgetPlugin('member');
    }
});

test('a kill the plugin reports moves the number on an open bingo card', async ({ as }) => {
    const [{ id: squareId }] = query('SELECT s.id FROM bingo_squares s JOIN bingo_cards c ON c.id = s.bingo_card_id WHERE c.event_id = ? AND s.position = 0', [eventId(EVENT)]);
    askForKills('bingo_squares', squareId);
    run('INSERT INTO event_participants (id, event_id, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [randomUUID(), eventId(EVENT), user('e2e_member').id, now(), now()]);
    const report = plugin('member');

    try {
        const page = await as('member');
        await openConnected(page, EVENT);
        await expect(page.getByText('0 / 5').first()).toBeVisible();

        expect(await report(204)).toEqual([1]);
        await expect(page.getByText('1 / 5').first()).toBeVisible({ timeout: 20_000 });
    } finally {
        askForNothing('bingo_squares', squareId);
        forgetPlugin('member');
    }
});

test('a kill the plugin reports moves the number in an open battle', async ({ as }) => {
    const battle = 'E2E Battle';
    resetBattle(battle);
    const [{ id: squareId }] = query('SELECT s.id FROM battle_squares s JOIN battle_seas b ON b.id = s.battle_sea_id WHERE b.event_id = ? AND s.position = 0', [eventId(battle)]);
    askForKills('battle_squares', squareId);
    const report = plugin('red');

    try {
        const page = await as('red');
        await openConnected(page, battle);
        await page.locator('[data-sea="far"] [data-square="A1"]').click();
        await expect(page.getByText('0 of 5 done.').first()).toBeVisible();

        expect(await report(204)).toEqual([1]);
        await expect(page.getByText('1 of 5 done.').first()).toBeVisible({ timeout: 20_000 });
    } finally {
        askForNothing('battle_squares', squareId);
        forgetPlugin('red');
        resetBattle(battle);
    }
});
