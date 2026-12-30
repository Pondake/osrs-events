import { test, expect, hydrated } from './fixtures.js';

/** The plugin's entry in the Guides menu, which follows the site setting. */
test('a visitor lands on the plugin on the home page, a member on its settings', async ({ page, as }) => {
    await page.goto('/');
    await hydrated(page);
    await page.getByRole('banner').getByRole('button', { name: 'Guides' }).hover();
    await page.getByRole('link', { name: 'RuneLite plugin' }).click();
    await expect(page.getByRole('heading', { name: 'Watch a square tick itself off' })).toBeInViewport();

    const member = await as('member');

    await member.goto('/events');
    await hydrated(member);
    await member.getByRole('banner').getByRole('button', { name: 'Guides' }).hover();
    await member.getByRole('link', { name: 'RuneLite plugin' }).click();
    await expect(member).toHaveURL(/\/settings\/runelite$/);
});

test('on a phone the menu closes and shows the plugin', async ({ page }) => {
    await page.setViewportSize({ width: 412, height: 860 });
    await page.goto('/');
    await hydrated(page);
    await page.getByRole('button', { name: 'Open menu' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Guides' }).first().click();
    await page.getByRole('link', { name: 'RuneLite plugin' }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Watch a square tick itself off' })).toBeInViewport();
});
