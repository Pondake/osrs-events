import { randomUUID } from 'node:crypto';
import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, query, run, user } from './support/db.js';

/**
 * Teams a host makes for one event: a player picks one while joining and may
 * change it before the start, and the host moves players from the participants
 * page.
 */
const TITLE = 'Starts next month';
const TEAMS = ['E2E Dragons', 'E2E Goblins'];

const teamOf = (seat) => query(
    'SELECT t.name FROM team_members m JOIN teams t ON t.id = m.team_id WHERE m.user_id = ? AND t.event_id = ?',
    [user(seat).id, eventId(TITLE)],
).map((row) => row.name);

let before;

function clean() {
    const id = eventId(TITLE);

    run('DELETE FROM player_boards WHERE team_id IN (SELECT id FROM teams WHERE event_id = ?)', [id]);
    run('DELETE FROM team_members WHERE team_id IN (SELECT id FROM teams WHERE event_id = ?)', [id]);
    run('DELETE FROM board_teams WHERE event_id = ?', [id]);
    run('DELETE FROM teams WHERE event_id = ?', [id]);
    run('DELETE FROM event_participants WHERE event_id = ? AND user_id IN (?, ?)', [id, user('e2e_member').id, user('e2e_owner').id]);
    run('DELETE FROM board_accesses WHERE event_id = ? AND user_id = ?', [id, user('e2e_member').id]);
}

test.beforeEach(() => {
    clearThrottles();
    const id = eventId(TITLE);
    before = query('SELECT mode, access_mode FROM events WHERE id = ?', [id])[0];
    clean();
    run("UPDATE events SET mode = 'TEAM', access_mode = 'OPEN', players_pick_team = 1 WHERE id = ?", [id]);

    const now = new Date().toISOString().replace('T', ' ').slice(0, 19);

    for (const name of TEAMS) {
        const team = randomUUID();
        run('INSERT INTO teams (id, name, event_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [team, name, id, now, now]);
        run('INSERT INTO board_teams (id, team_id, event_id) VALUES (?, ?, ?)', [randomUUID(), team, id]);
    }
});

test.afterEach(() => {
    clean();
    run('UPDATE events SET mode = ?, access_mode = ?, players_pick_team = 1 WHERE id = ?', [before.mode, before.access_mode, eventId(TITLE)]);
});

test('a player picks a team while joining, and changes it before the start', async ({ as }) => {
    const member = await as('member');

    await member.goto(`/events/${eventId(TITLE)}`);
    await hydrated(member);
    await member.getByRole('button', { name: 'Join event' }).filter({ visible: true }).first().click();

    const dialog = member.getByRole('dialog');
    await expect(dialog.getByRole('button', { name: 'Join with this team' })).toBeDisabled();
    await dialog.getByRole('radio', { name: 'E2E Dragons' }).click();
    await dialog.getByRole('button', { name: 'Join with this team' }).click();
    await expect(dialog).toHaveCount(0);
    expect(teamOf('e2e_member')).toEqual(['E2E Dragons']);

    await member.getByRole('button', { name: 'More actions' }).click();
    await member.getByRole('menuitem', { name: 'Change team' }).click();
    await dialog.getByRole('radio', { name: 'E2E Goblins' }).click();
    await dialog.getByRole('button', { name: 'Change team' }).click();
    await expect(dialog).toHaveCount(0);
    expect(teamOf('e2e_member')).toEqual(['E2E Goblins']);
});

test('with the choice off a player waits, and the host puts them on a team', async ({ as }) => {
    run('UPDATE events SET players_pick_team = 0 WHERE id = ?', [eventId(TITLE)]);
    const member = await as('member');

    await member.goto(`/events/${eventId(TITLE)}`);
    await hydrated(member);
    await member.getByRole('button', { name: 'Join event' }).filter({ visible: true }).first().click();
    await expect(member.getByText('Waiting for a team')).toBeVisible();

    const owner = await as('owner');
    await owner.goto(`/events/${eventId(TITLE)}/participants`);
    await hydrated(owner);
    const name = query('SELECT nickname, discord_username FROM users WHERE id = ?', [user('e2e_member').id])[0];
    await owner.getByRole('combobox', { name: `Team of ${name.nickname || name.discord_username}` }).click();
    await owner.getByRole('option', { name: 'E2E Dragons' }).click();
    await expect(owner.getByText('Team updated for').first()).toBeAttached();
    expect(teamOf('e2e_member')).toEqual(['E2E Dragons']);

    const own = owner.getByRole('combobox', { name: 'Team of Owner' });
    await expect(own).toContainText('Not playing');
    await own.click();
    await owner.getByRole('option', { name: 'E2E Goblins' }).click();
    await expect(own).toContainText('E2E Goblins');
    expect(teamOf('e2e_owner')).toEqual(['E2E Goblins']);

    await member.reload();
    await hydrated(member);
    await expect(member.getByText('Waiting for a team')).toHaveCount(0);
});

test('teams made while creating an event are stored with it, without the host in them', async ({ as }) => {
    const creator = await as('creator');

    await creator.goto('/my-events');
    await hydrated(creator);
    await creator.getByRole('button', { name: 'Create Event' }).first().click();

    const dialog = creator.getByRole('dialog', { name: 'Create event' });
    const next = () => dialog.getByRole('button', { name: 'Next', exact: true }).click();
    // The stepper announces the same words to screen readers; this is the counter in the footer.
    const counter = (text) => dialog.locator('span').filter({ hasText: text });

    await dialog.getByRole('button', { name: 'Start from scratch' }).click();
    await dialog.getByRole('button', { name: /^Snakes/ }).click();
    await next();
    await dialog.getByRole('textbox', { name: 'Title' }).fill('E2E Made teams');
    await next();
    await dialog.getByRole('button', { name: /^Team Each team/ }).click();
    await next();
    await expect(counter('Step 5 of 7')).toBeVisible();
    await next();
    await expect(counter('Step 6 of 7')).toBeVisible();
    await next();

    for (const name of ['E2E First', 'E2E Second', 'E2E Third']) {
        await dialog.getByRole('button', { name: 'New team' }).click();
        const team = creator.getByRole('dialog', { name: 'Create team' });
        await team.getByRole('textbox').first().fill(name);
        await team.getByRole('button', { name: 'Create', exact: true }).click();
        await expect(dialog.getByText(name)).toBeVisible();
    }

    await dialog.getByText('E2E Second').locator('..').getByRole('button', { name: 'Remove' }).click();
    await expect(dialog.getByText('E2E Second')).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Create event' }).click();
    await expect(dialog).toHaveCount(0);

    const id = eventId('E2E Made teams');
    expect(query('SELECT name FROM teams WHERE event_id = ? ORDER BY name', [id]).map((row) => row.name)).toEqual(['E2E First', 'E2E Third']);
    expect(query('SELECT m.id FROM team_members m JOIN teams t ON t.id = m.team_id WHERE t.event_id = ?', [id])).toEqual([]);

    run('DELETE FROM events WHERE id = ?', [id]);
});

test('a battle between two teams of the host still lets players pick one', async ({ as }) => {
    const id = eventId('E2E Battle setup');
    const teams = query('SELECT team_id FROM board_teams WHERE event_id = ?', [id]).map((row) => row.team_id);

    try {
        teams.forEach((team) => run('UPDATE teams SET event_id = ? WHERE id = ?', [id, team]));
        const creator = await as('creator');

        await creator.goto(`/events/${id}`);
        await hydrated(creator);
        await creator.getByRole('button', { name: 'Join event' }).click();
        await expect(creator.getByRole('dialog').getByRole('radio')).toHaveCount(2);
    } finally {
        teams.forEach((team) => run('UPDATE teams SET event_id = NULL WHERE id = ?', [team]));
    }
});
