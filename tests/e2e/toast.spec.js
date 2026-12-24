import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, resetEvent } from './support/db.js';

const EVENT = 'E2E Bingo instant';

test.beforeEach(() => {
    clearThrottles();
    resetEvent(EVENT);
});

test.afterEach(() => resetEvent(EVENT));

// Both messages share one toast. 4600 catches the first one still open and
// about to close, 5050 catches it on its way out.
for (const delay of [4600, 5050]) {
    test(`a second message ${delay}ms after the first stays as long as any other`, async ({ as }) => {
        const page = await as('member');

        await page.goto(`/events/${eventId(EVENT)}`);
        await hydrated(page);

        await page.getByRole('button', { name: 'Square 1', exact: true }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Mark as done' }).click();
        await expect(page.getByText('Square marked').first()).toBeVisible();

        const shownAt = Date.now();

        await page.getByRole('button', { name: 'Open your claim for this square' }).click();
        const withdraw = page.getByRole('dialog').getByRole('button', { name: 'Withdraw claim' });
        await expect(withdraw).toBeVisible();

        // The answer takes a moment to come back, so ask for it a little early.
        await page.waitForTimeout(Math.max(0, delay - 300 - (Date.now() - shownAt)));
        await withdraw.click();

        await expect(page.getByText('Square cleared').first()).toBeVisible();
        await page.waitForTimeout(2000);
        await expect(page.getByText('Square cleared').first()).toBeVisible({ timeout: 1 });
    });
}
