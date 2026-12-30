import { test, expect, hydrated } from './fixtures.js';
import { clearThrottles, eventId, resetEvent, resetSettings, run } from './support/db.js';

/**
 * Several checkboxes under one label in the event settings. Each has to answer
 * to its own text: given one shared id, a click on any of them ticked the first.
 */
const EVENT = 'E2E Bingo instant';

function reset() {
    resetSettings();
    resetEvent(EVENT);
    run('UPDATE bingo_cards SET win_lines = NULL WHERE event_id = ?', [eventId(EVENT)]);
}

test.beforeEach(() => {
    clearThrottles();
    reset();
    run("INSERT INTO settings (key, value) VALUES ('discord_webhooks_enabled', 'true')");
});

test.afterEach(() => reset());

async function openSettings(page, tab) {
    await page.goto(`/events/${eventId(EVENT)}`);
    await hydrated(page);
    await page.getByRole('button', { name: 'Manage', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Event settings' }).click();
    await page.getByRole('dialog').getByRole('tab', { name: tab }).click();

    return page.getByRole('dialog');
}

test('the lines that count on a bingo card are ticked by their own label', async ({ as }) => {
    const page = await as('owner');
    const dialog = await openSettings(page, 'Format');
    const box = (name) => dialog.getByRole('checkbox', { name });

    for (const name of ['Rows', 'Columns', 'Diagonals']) await expect(box(name)).toBeChecked();

    await dialog.getByText('Diagonals', { exact: true }).click();
    await expect(box('Diagonals')).not.toBeChecked();
    await expect(box('Rows')).toBeChecked();

    // The last one stays: a card without lines cannot be won.
    await dialog.getByText('Rows', { exact: true }).click();
    await expect(box('Rows')).not.toBeChecked();
    await dialog.getByText('Columns', { exact: true }).click();
    await expect(box('Columns')).toBeChecked();
});

test('what goes to the Discord channel is ticked by its own label', async ({ as }) => {
    const page = await as('owner');
    const dialog = await openSettings(page, 'Announcements');
    const box = (name) => dialog.getByRole('checkbox', { name });
    const before = await dialog.getByRole('checkbox').evaluateAll((boxes) => boxes.map((el) => el.getAttribute('aria-checked')));
    const paused = await box('The event is paused').isChecked();

    await dialog.getByText('The event is paused', { exact: true }).click();
    await expect(box('The event is paused')).toBeChecked({ checked: !paused });

    const after = await dialog.getByRole('checkbox').evaluateAll((boxes) => boxes.map((el) => el.getAttribute('aria-checked')));

    expect(after.filter((state, i) => state !== before[i])).toHaveLength(1);
});
