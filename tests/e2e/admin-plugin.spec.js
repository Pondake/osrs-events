import { createHash, randomUUID } from 'node:crypto';
import { test, expect, hydrated } from './fixtures.js';
import { run, user } from './support/db.js';

/**
 * What the plugin's traffic looks like to an admin. The requests are real ones
 * against the plugin API, made with a code planted for the member seat, so
 * what the page shows is what the counter recorded.
 */
const CODE = 'ose_e2e_plugin_activity_code_0123456789abcd';

function plantCode() {
    const member = user('e2e_member');

    run('DELETE FROM plugin_tokens WHERE user_id = ?', [member.id]);
    run(
        "INSERT INTO plugin_tokens (id, user_id, token_hash, hint, created_at, updated_at) VALUES (?, ?, ?, 'abcd', datetime('now'), datetime('now'))",
        [randomUUID(), member.id, createHash('sha256').update(CODE).digest('hex')],
    );
}

function cleanUp() {
    run('DELETE FROM plugin_tokens WHERE user_id = ?', [user('e2e_member').id]);
    run('DELETE FROM plugin_request_stats');
}

test.beforeEach(() => {
    cleanUp();
    plantCode();
});

test.afterEach(() => cleanUp());

test('requests, failures and the accounts behind them reach the admin page', async ({ as, playwright, baseURL }) => {
    const plugin = await playwright.request.newContext({ baseURL });
    const headers = { Accept: 'application/json', 'X-Plugin-Version': '9.9.9' };

    expect((await plugin.get('/api/plugin/v1/events', { headers: { ...headers, Authorization: `Bearer ${CODE}`, 'X-Plugin-Failures': 'completions:504:3' } })).status()).toBe(200);
    expect((await plugin.get('/api/plugin/v1/events', { headers: { ...headers, Authorization: 'Bearer ose_not_a_real_code' } })).status()).toBe(401);
    await plugin.dispose();

    const admin = await as('admin');
    await admin.goto('/admin/plugin?period=24h');
    await hydrated(admin);

    const errors = admin.locator('table').filter({ hasText: 'Last message' });
    await expect(errors.getByRole('row').filter({ hasText: 'Gateway timeout' })).toContainText('Reported by the plugin');
    await expect(errors.getByRole('row').filter({ hasText: 'Unknown plugin code' })).toContainText('Answered by the site');

    const accounts = admin.locator('table').filter({ hasText: 'Claims' });
    await expect(accounts.getByRole('row').filter({ hasText: 'Member' })).toContainText('9.9.9');
    await accounts.getByRole('link', { name: /Member/ }).hover();
    await expect(admin.getByText('@e2e_member')).toBeVisible();
    await accounts.getByRole('button', { name: 'Claims' }).click();
    await expect(accounts.getByRole('columnheader', { name: 'Claims' })).toHaveAttribute('aria-sort', 'descending');
    await expect(admin).toHaveURL(/sort=claims/);
    await admin.getByRole('textbox', { name: 'Search name or RSN' }).fill('nobody like this');
    await expect(admin.getByText('No account matches this search.')).toBeVisible();
    await admin.getByRole('textbox', { name: 'Search name or RSN' }).fill('e2e_mem');
    await expect(accounts.getByRole('row').filter({ hasText: 'Member' })).toBeVisible();

    await expect(admin.locator('a[href="/admin/users?role=plugin"]')).toHaveCount(1);
    await admin.goto('/admin/users?role=plugin');
    await hydrated(admin);
    const row = admin.locator('.divide-y > div:not([data-slot])').filter({ hasText: '@e2e_member' });
    await expect(row).toContainText('Plugin: 3 failed this week');
    await expect(admin.locator('.divide-y > div:not([data-slot])').filter({ hasText: '@e2e_creator' })).toHaveCount(0);

    await row.getByRole('link').first().click();
    await expect(admin.getByText('Plugin, last 30 days')).toBeVisible();
    await expect(admin.getByText('completions').first()).toBeVisible();

    await admin.goto('/admin/plugin?period=24h');
    await hydrated(admin);
    await admin.getByRole('button', { name: 'Last 30 days' }).click();
    await expect(admin).toHaveURL(/period=30d/);
    await expect(admin.getByText('Requests per day (UTC)')).toBeVisible();
});

test('the page is admin-only', async ({ as }) => {
    const member = await as('member', { allow: [[403, /\/admin\/plugin/]] });

    const response = await member.goto('/admin/plugin');

    expect(response.status()).toBe(403);
});
