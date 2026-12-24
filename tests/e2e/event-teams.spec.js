import { randomUUID } from 'node:crypto';
import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, query, run, user } from './support/db.js';

/**
 * Adding and removing a team from the settings modal. Both go through fetch(),
 * and a redirect answered to that DELETE was once repeated on the event's own
 * URL, deleting the whole event. Checked the way it was reported: the event is
 * still there afterwards, with its tiles.
 */
const TITLE = 'E2E Lockout';
const SPARE = 'E2E Spare Team';

function teamsOf(id) {
    return query('SELECT t.name FROM board_teams b JOIN teams t ON t.id = b.team_id WHERE b.event_id = ? ORDER BY t.name', [id]).map((r) => r.name);
}

function reset() {
    const id = eventId(TITLE);

    run('UPDATE events SET deleted_at = NULL WHERE id = ?', [id]);
    run(`DELETE FROM teams WHERE name = ?`, [SPARE]);

    for (const name of ['E2E Reds', 'E2E Blues']) {
        const team = query('SELECT id FROM teams WHERE name = ?', [name])[0].id;

        if (!query('SELECT 1 FROM board_teams WHERE event_id = ? AND team_id = ?', [id, team]).length) {
            run('INSERT INTO board_teams (id, team_id, event_id) VALUES (?, ?, ?)', [randomUUID(), team, id]);
        }
    }
}

test.beforeEach(() => {
    clearThrottles();
    reset();

    const team = randomUUID();
    const now = new Date().toISOString().replace('T', ' ').slice(0, 19);

    run('INSERT INTO teams (id, name, created_at, updated_at) VALUES (?, ?, ?, ?)', [team, SPARE, now, now]);
    run("INSERT INTO team_members (id, team_id, user_id, role) VALUES (?, ?, ?, 'OWNER')", [randomUUID(), team, user('e2e_owner').id]);
});

test.afterEach(() => reset());

async function openTeams(page) {
    await page.goto(`/events/${eventId(TITLE)}`);
    await hydrated(page);
    await page.getByRole('button', { name: 'Manage', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Event settings' }).click();

    const dialog = page.getByRole('dialog');

    await dialog.getByRole('tab', { name: 'Team assignment' }).click();
    await expect(dialog.getByText('E2E Reds')).toBeVisible();

    return dialog;
}

test('removing a team takes the team off and leaves the event standing', async ({ as }) => {
    const owner = await as('owner');
    const id = eventId(TITLE);
    const dialog = await openTeams(owner);

    await dialog.getByText('E2E Reds').locator('..').getByRole('button', { name: 'Remove' }).click();
    await expect(dialog.getByText('E2E Reds')).toHaveCount(0);

    expect(teamsOf(id)).toEqual(['E2E Blues']);
    expect(query('SELECT deleted_at FROM events WHERE id = ?', [id])[0].deleted_at).toBeNull();

    await owner.goto(`/events/${id}`);
    await hydrated(owner);
    await expect(owner.getByRole('heading', { name: TITLE })).toBeVisible();
});

test('adding a team puts it on the event and leaves the event standing', async ({ as }) => {
    const owner = await as('owner');
    const id = eventId(TITLE);
    const dialog = await openTeams(owner);

    await dialog.getByRole('combobox').click();
    await owner.getByRole('option', { name: SPARE }).click();
    await expect(dialog.getByText(SPARE).locator('..').getByRole('button', { name: 'Remove' })).toBeVisible();

    expect(teamsOf(id)).toEqual(['E2E Blues', 'E2E Reds', SPARE]);
    expect(query('SELECT deleted_at FROM events WHERE id = ?', [id])[0].deleted_at).toBeNull();
});

test('a team made from the settings goes on the event and keeps unsaved changes', async ({ as }) => {
    const owner = await as('owner');
    const id = eventId(TITLE);
    const dialog = await openTeams(owner);

    await dialog.getByRole('tab', { name: 'Basics' }).click();
    await dialog.getByRole('textbox', { name: 'Title' }).fill('E2E Unsaved title');
    await dialog.getByRole('tab', { name: 'Team assignment' }).click();

    await dialog.getByRole('button', { name: 'New team' }).click();
    const newTeam = owner.getByRole('dialog', { name: 'Create team' });
    await newTeam.getByRole('textbox').first().fill('E2E Fresh Crew');
    await newTeam.getByRole('button', { name: 'Create', exact: true }).click();

    await expect(dialog.getByText('E2E Fresh Crew').locator('..').getByRole('button', { name: 'Remove' })).toBeVisible();
    expect(teamsOf(id)).toContain('E2E Fresh Crew');
    expect(query("SELECT m.id FROM team_members m JOIN teams t ON t.id = m.team_id WHERE t.name = 'E2E Fresh Crew'")).toEqual([]);
    await dialog.getByRole('tab', { name: 'Basics' }).click();
    await expect(dialog.getByRole('textbox', { name: 'Title' })).toHaveValue('E2E Unsaved title');

    run("DELETE FROM teams WHERE name = 'E2E Fresh Crew'");
});
