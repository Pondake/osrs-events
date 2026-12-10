import { randomUUID } from 'node:crypto';
import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, run, user } from './support/db.js';

/**
 * The global leaderboards from both ends: the visitor who reads them and the
 * player who turns themselves off in Settings → Privacy. The finished race is
 * made here, because the seeder's events are all still running.
 */
const RACE = 'E2E Finished Race';

function removeRace() {
    const ids = `SELECT id FROM events WHERE title = '${RACE}'`;

    run(`DELETE FROM event_standings WHERE event_id IN (${ids})`);
    run(`DELETE FROM event_participants WHERE event_id IN (${ids})`);
    run(`DELETE FROM events WHERE title = ?`, [RACE]);
}

test.beforeEach(() => {
    removeRace();

    const id = randomUUID();
    const member = user('e2e_member');
    const now = new Date().toISOString().slice(0, 19).replace('T', ' ');
    const ended = new Date(Date.now() - 3 * 86_400_000).toISOString().slice(0, 19).replace('T', ' ');
    const started = new Date(Date.now() - 20 * 86_400_000).toISOString().slice(0, 19).replace('T', ' ');

    run(
        `INSERT INTO events (id, title, type, metric, mode, access_mode, is_listed, start_date, end_date, created_at, updated_at)
         VALUES (?, ?, 'SKILL_RACE', 'fishing', 'SOLO', 'OPEN', 1, ?, ?, ?, ?)`,
        [id, RACE, started, ended, now, now],
    );
    run('INSERT INTO event_participants (id, event_id, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [randomUUID(), id, member.id, now, now]);
    run(
        `INSERT INTO event_standings (id, event_id, user_id, username, start_value, end_value, gained, synced_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, 0, 123456, 123456, ?, ?, ?)`,
        [randomUUID(), id, member.id, member.osrs_username, now, now, now],
    );
    run('UPDATE users SET leaderboard_opt_out_at = NULL WHERE id = ?', [member.id]);
    clearThrottles();
});

test.afterEach(() => {
    removeRace();
    run("UPDATE users SET leaderboard_opt_out_at = NULL WHERE discord_username = 'e2e_member'");
    clearThrottles();
});

test('a visitor sees who played and the hall of fame record', async ({ page }) => {
    const name = user('e2e_member').osrs_username;

    await page.goto('/leaderboards');
    await hydrated(page);

    await page.getByRole('tab', { name: 'Events played' }).click();
    await expect(page.locator('main').getByText(name).first()).toBeVisible();

    await page.getByRole('tab', { name: 'Hall of fame' }).click();
    await expect(page.getByText('+123,456')).toBeVisible();
    await expect(page.getByRole('link', { name: RACE })).toBeVisible();
});

test('turning it off in Privacy takes the player off the leaderboards', async ({ as }) => {
    const page = await as('member');
    const name = user('e2e_member').osrs_username;

    await page.goto('/settings/privacy');
    await hydrated(page);
    await page.getByRole('switch', { name: 'Show me on the global leaderboards' }).click();
    await expect(page.getByText('Privacy settings saved').first()).toBeVisible();

    await page.goto('/leaderboards');
    await hydrated(page);
    await page.getByRole('tab', { name: 'Events played' }).click();

    await expect(page.getByText("You're hidden from the global leaderboards")).toBeVisible();
    await expect(page.locator('main').getByText(name)).toHaveCount(0);
});
