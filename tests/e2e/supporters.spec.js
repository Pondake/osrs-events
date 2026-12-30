import { test, expect, hydrated } from './fixtures.js';
import { PHP_WORKERS } from './support/env.js';

/** The camp on /supporters: an admin fills it with demo people, and sees it happen on a second screen. */
test.use({ stream: 'live' });
test.skip(PHP_WORKERS < 2, 'needs a server that answers several requests at once (E2E_PHP_WORKERS=4 on Windows)');

async function clearDemo(page) {
    await page.goto('/admin/supporters');
    await hydrated(page);

    const clear = page.getByRole('button', { name: 'Remove all' });

    if (await clear.isVisible()) await clear.click();
    await expect(clear).toBeHidden();
}

test('plus and minus move demo people in and out, live on another open page', async ({ page, as }) => {
    const admin = await as('admin');
    const screen = await as('admin');

    await clearDemo(admin);

    const connected = screen.waitForResponse(/\/admin\/stream\/supporters/);
    await screen.goto('/supporters');
    await hydrated(screen);
    await connected;
    // The first message is the state the page already shows.
    await screen.waitForTimeout(1500);

    await admin.getByRole('button', { name: 'Add a demo person' }).click();
    await expect(screen.getByRole('listitem').filter({ hasText: 'Oak Wren', visible: true })).toBeVisible({ timeout: 15_000 });

    await admin.getByRole('button', { name: 'Add a demo clan' }).click();
    await expect(screen.getByRole('listitem').filter({ hasText: 'Iron Lanterns', visible: true })).toBeVisible({ timeout: 15_000 });

    await page.goto('/supporters');
    await expect(page.getByRole('heading', { name: 'Supporters', exact: true })).toBeVisible();
    await expect(page.getByText('Oak Wren')).toHaveCount(0);
    await expect(page.getByText('Demo supporters')).toHaveCount(0);

    await admin.getByRole('button', { name: 'Remove a demo person' }).click();
    await expect(screen.getByRole('listitem').filter({ hasText: 'Oak Wren', visible: true })).toBeHidden({ timeout: 15_000 });

    await clearDemo(admin);
});

test('an admin adds a real supporter from the page itself', async ({ as }) => {
    const admin = await as('admin');

    await admin.goto('/supporters');
    await hydrated(admin);
    await admin.getByRole('button', { name: 'Add supporter' }).click();

    const dialog = admin.getByRole('dialog');
    await dialog.getByRole('textbox').first().fill('E2E Camper');
    // By its label, and it has to be that one that gets ticked.
    await dialog.getByText('Code contributors', { exact: true }).click();
    await expect(dialog.getByRole('checkbox', { name: 'Code contributors' })).toBeChecked();
    await expect(dialog.getByRole('checkbox', { name: 'Beta testers' })).not.toBeChecked();
    await dialog.getByRole('switch', { name: 'They agreed to be listed' }).click();
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toBeHidden();
    await expect(admin.getByRole('listitem').filter({ hasText: 'E2E Camper', visible: true })).toContainText('Code');

    await admin.goto('/admin/supporters');
    await hydrated(admin);
    admin.once('dialog', (box) => box.accept());
    await admin.getByRole('button', { name: 'Delete' }).last().click();
    await expect(admin.getByText('E2E Camper')).toHaveCount(0);
});
