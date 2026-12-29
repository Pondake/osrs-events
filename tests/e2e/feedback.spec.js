import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, run } from './support/db.js';

/** From both ends: the person who sends something, and the admin who gets it. */
test.beforeEach(() => {
    clearThrottles();
    run("DELETE FROM feedback WHERE message LIKE 'E2E %'");
});

async function send(page, message, { website } = {}) {
    await page.goto('/feedback');
    await hydrated(page);
    await page.getByLabel('Your message').fill(message);
    if (website) await page.locator('#feedback-website').fill(website, { force: true });
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(page.getByText('Thanks, we got it')).toBeVisible();
}

test('a visitor sends an idea and an admin handles it', async ({ page, as }) => {
    await send(page, 'E2E show who is closest to a line');

    const admin = await as('admin');
    await admin.goto('/admin/feedback');
    await hydrated(admin);

    const row = admin.getByRole('listitem').filter({ hasText: 'E2E show who is closest' });
    await expect(row).toContainText('Not signed in');
    await row.getByRole('button', { name: 'Mark as handled' }).click();
    await expect(row).toHaveCount(0);

    await admin.getByRole('link', { name: /^Handled/ }).click();
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: 'Delete' }).click();
    await admin.getByRole('dialog').getByRole('button', { name: 'Delete' }).click();
    await expect(row).toHaveCount(0);
});

test('a filled honeypot looks the same to the sender and lands in spam', async ({ page, as }) => {
    await send(page, 'E2E buy gold now', { website: 'https://spam.example' });

    const admin = await as('admin');
    await admin.goto('/admin/feedback');
    await hydrated(admin);

    const row = admin.getByRole('listitem').filter({ hasText: 'E2E buy gold now' });
    await expect(row).toHaveCount(0);

    await admin.getByRole('link', { name: /^Spam/ }).click();
    await row.getByRole('button', { name: 'Not spam' }).click();
    await admin.getByRole('link', { name: /^Open/ }).click();
    await expect(row).toBeVisible();
});

test('too many in a row keeps the text on the form', async ({ page, watcher }) => {
    watcher.allowConsole(/message/);

    for (let i = 0; i < 5; i++) await send(page, `E2E number ${i}`);

    await page.goto('/feedback');
    await hydrated(page);
    await page.getByLabel('Your message').fill('E2E one too many');
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(page.getByText('You have sent a few messages')).toBeVisible();
    await expect(page.getByLabel('Your message')).toHaveValue('E2E one too many');
});
