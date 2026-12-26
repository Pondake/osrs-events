import { test, expect, hydrated } from './fixtures.js';
import { eventId } from './support/db.js';

/** A deploy as the browser sees it: every request a 503 page until it is over. */
async function deploy(page) {
    let running = true;
    const down = (route) => (running
        ? route.fulfill({ status: 503, contentType: 'text/html', headers: { Refresh: '15' }, body: '<h1>Back in a moment</h1>' })
        : route.fallback());

    page.watcher.allow(503, /./);
    await page.route((url) => ! url.pathname.startsWith('/build/'), down);

    return () => { running = false; };
}

const notice = (page) => page.getByText('We are rolling out an update', { exact: true });

test('a page clicked during a deploy opens by itself afterwards', async ({ as }) => {
    const page = await as('member');
    await page.goto('/settings/profile');
    await hydrated(page);
    const finish = await deploy(page);

    await page.locator('main nav').getByRole('link', { name: 'Account' }).click();
    await expect(notice(page)).toBeVisible();
    await expect(page.locator('#inertia-error-dialog, iframe')).toHaveCount(0);

    finish();
    await expect(page).toHaveURL(/\/settings\/account$/, { timeout: 15_000 });
    await hydrated(page);
    await expect(notice(page)).toHaveCount(0);
});

test('a save that hits a deploy keeps the change on screen', async ({ as }) => {
    const page = await as('member');
    await page.goto('/settings/notifications');
    await hydrated(page);
    // The email switch saves by itself; this needs one that waits for Save.
    const field = page.locator('[role="switch"]:not(#event-emails)').first();
    const before = await field.getAttribute('aria-checked');
    await field.click();
    const finish = await deploy(page);

    await page.getByRole('button', { name: /^Save/ }).first().click();
    await expect(page.getByText('Your last action did not go through. You can try again in a minute or two.', { exact: true })).toBeVisible();

    finish();
    await expect(page.getByText('The update is done', { exact: true })).toBeVisible({ timeout: 15_000 });
    await expect(field).not.toHaveAttribute('aria-checked', before);
});

test('an event left open during a deploy reloads itself', async ({ as }) => {
    const page = await as('member');
    page.watcher.allowConsole(/./);
    const finish = await deploy(page);
    finish();

    // The live channel is refused once, which is where the browser gives up on it.
    let refused = false;
    let loads = 0;
    page.on('load', () => { loads += 1; });
    await page.route(/\/events\/[^/]+\/stream/, (route) => {
        if (refused) return route.fallback();
        refused = true;

        return route.fulfill({ status: 503, contentType: 'text/html', body: '' });
    });
    let probes = 0;
    await page.route('**/api/ping', (route) => (probes++ < 2 ? route.fulfill({ status: 503, body: '' }) : route.fallback()));

    await page.goto(`/events/${eventId('E2E Ladder')}`);
    await expect(notice(page)).toBeVisible();
    await expect.poll(() => loads, { timeout: 15_000 }).toBe(2);
});
