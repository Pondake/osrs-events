import { randomUUID } from 'node:crypto';
import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, query, run, user } from './support/db.js';

const TEAM = 'E2E Server Team';
const TEMPLATE = 'E2E Server Template';
const EVENT = 'E2E Lockout';
const SERVERS = ['Allkeyshop', 'BA Boosts', 'BATTERIJ', 'Blu OSRS', 'Darudel', 'Iron Keep', 'Karamja Crew', 'Lumbridge Locals', 'Varrock Vanguard'];
const guildId = (index) => `9000000000000000${index}`;

let original;

function reset() {
    original ??= query('SELECT id, access_mode, required_guild_id FROM events WHERE id = ?', [eventId(EVENT)])[0];

    run('DELETE FROM teams WHERE name = ?', [TEAM]);
    run('DELETE FROM event_blueprints WHERE title = ?', [TEMPLATE]);
    run('UPDATE events SET access_mode = ?, required_guild_id = ? WHERE id = ?', [original.access_mode, original.required_guild_id, original.id]);
    run("DELETE FROM user_guilds WHERE guild_id LIKE '9000000000000000%'");
}

test.beforeEach(() => {
    clearThrottles();
    reset();

    SERVERS.forEach((name, index) => {
        run('INSERT INTO user_guilds (id, user_id, guild_id, guild_name) VALUES (?, ?, ?, ?)', [randomUUID(), user('e2e_owner').id, guildId(index), name]);
    });
});

test.afterEach(() => reset());

async function pick(page, trigger) {
    await trigger.click();

    const search = page.getByRole('combobox', { name: 'Search', exact: true });

    await expect(search).toBeFocused();
    await expect(page.getByRole('option', { name: 'Darudel' })).toBeVisible();
    await search.fill('varr');
    await expect(page.getByRole('option')).toHaveCount(1);
    await page.getByRole('option', { name: 'Varrock Vanguard' }).click();
}

async function openSettings(page) {
    await page.goto(`/events/${eventId(EVENT)}`);
    await hydrated(page);
    await page.getByRole('button', { name: 'Manage', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Event settings' }).click();

    return page.getByRole('dialog');
}

for (const width of [1280, 375]) {
    test(`the Discord server of a team is found by typing its name at ${width}`, async ({ as }) => {
        const page = await as('owner');

        await page.setViewportSize({ width, height: 800 });
        await page.goto('/teams');
        await hydrated(page);
        await page.getByRole('button', { name: 'Create team' }).first().click();

        const dialog = page.getByRole('dialog', { name: 'Create team' });

        await dialog.getByPlaceholder('e.g. Dragon Slayers').fill(TEAM);
        await pick(page, dialog.getByText('No server (private team)'));
        await expect(dialog.getByText('Varrock Vanguard')).toBeVisible();

        await dialog.getByRole('button', { name: 'Create', exact: true }).click();
        await expect(dialog).toBeHidden();
        expect(query('SELECT guild_id FROM teams WHERE name = ?', [TEAM])[0].guild_id).toBe(guildId(8));
    });
}

test('the server an event is limited to is found by typing its name', async ({ as }) => {
    const page = await as('owner');
    const dialog = await openSettings(page);

    await dialog.getByRole('tab', { name: 'Access', exact: true }).click();
    await dialog.getByRole('button', { name: 'Discord server (members only)' }).click();
    await pick(page, dialog.getByText('Pick a server', { exact: true }));
    await expect(dialog.getByText('Varrock Vanguard')).toBeVisible();

    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect.poll(() => query('SELECT required_guild_id FROM events WHERE id = ?', [original.id])[0].required_guild_id).toBe(guildId(8));
});

test('the server a template is shared with is found by typing its name', async ({ as }) => {
    const page = await as('owner');

    await (await openSettings(page)).getByRole('button', { name: 'Save as template' }).click();

    const dialog = page.getByRole('dialog', { name: 'Save as template' });

    await dialog.getByRole('textbox').first().fill(TEMPLATE);
    await pick(page, dialog.getByText('Just me', { exact: true }));
    await expect(dialog.getByText('Varrock Vanguard')).toBeVisible();

    await dialog.getByRole('button', { name: 'Save template' }).click();
    await expect.poll(() => query('SELECT guild_id FROM event_blueprints WHERE title = ?', [TEMPLATE])[0]?.guild_id).toBe(guildId(8));
});
