import { test, expect, hydrated } from './fixtures.js';
import { query, run } from './support/db.js';

const setListed = (type, listed) => run('UPDATE events SET is_listed = ? WHERE type = ?', [listed, type]);

test.describe('the events page for one type', () => {
    let listed;

    test.beforeEach(() => {
        listed = query('SELECT id, is_listed FROM events');
        run('UPDATE events SET is_listed = 1');
    });

    test.afterEach(() => {
        for (const event of listed) run('UPDATE events SET is_listed = ? WHERE id = ?', [event.is_listed, event.id]);
    });

    test('a guide opens it filtered on its own type', async ({ page }) => {
        await page.goto('/osrs-bingo');
        await hydrated(page);
        await page.getByRole('link', { name: 'Browse public events' }).click();

        await expect(page).toHaveURL(/\/events\?type=bingo$/);
        await expect(page.getByRole('combobox', { name: 'Event type' })).toContainText('Bingo');
        await expect(page.getByRole('link', { name: /E2E Lockout/ })).toBeVisible();
        await expect(page.getByRole('link', { name: /E2E Ladder/ })).toHaveCount(0);

        await page.getByRole('combobox', { name: 'Event type' }).click();
        await page.getByRole('option', { name: 'All types' }).click();
        await expect(page).toHaveURL(/\/events$/);
        await expect(page.getByRole('link', { name: /E2E Ladder/ })).toBeVisible();
    });

    test('with nothing open it says so and suggests other events', async ({ page, as }) => {
        setListed('DROP_RACE', 0);

        await page.goto('/events?type=drop-race');
        await hydrated(page);
        await expect(page.getByText('No open Drop race events right now')).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Other open events' })).toBeVisible();

        const owner = await as('owner');

        await owner.goto('/events?type=skill-race');
        await hydrated(owner);
        await expect(owner.getByText('No open Skill race events right now')).toBeVisible();
        await expect(owner.getByRole('heading', { level: 2 })).toHaveText(['Community events', 'Your events']);
    });

    test('your own events link to My events, also when all of them are shown', async ({ as }) => {
        const member = await as('member');

        await member.goto('/events');
        await hydrated(member);
        await member.getByRole('link', { name: /^My events \(\d+\)$/ }).click();
        await expect(member).toHaveURL(/\/my-events$/);
    });

    test('with only your own open, yours comes first', async ({ as }) => {
        const owner = await as('owner');

        await owner.goto('/events?type=battleship');
        await hydrated(owner);
        await expect(owner.getByText('No other open Battleship events right now')).toBeVisible();
        await expect(owner.getByRole('heading', { level: 2 })).toHaveText(['Your events', 'Community events']);
        await expect(owner.getByRole('link', { name: /E2E Battle/ }).first()).toBeVisible();
    });
});
