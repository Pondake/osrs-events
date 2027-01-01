import { test, expect, hydrated, offersLeave, leaveEvent } from './fixtures.js';
import { eventId, query } from './support/db.js';

/**
 * Taking part in an event as two people at once: a player who joins and
 * claims a tile, and the host who is asked to check it. The things a page's
 * own tests cannot see are the ones between the two — a claim the host never
 * sees, an approval the player is never told about.
 */
const LADDER = 'E2E Ladder';

const position = (username) =>
    query(
        `SELECT pb.current_position AS position FROM player_boards pb
         JOIN users u ON u.id = pb.user_id
         JOIN boards b ON b.id = pb.board_id
         JOIN events e ON e.id = b.event_id
         WHERE u.discord_username = ? AND e.title = ?`,
        [username, LADDER],
    )[0]?.position;

test('a signed-out visitor who tries to join is taken to the login form', async ({ page }) => {
    await page.goto(`/events/${eventId(LADDER)}`);
    await hydrated(page);

    await page.getByRole('link', { name: 'Join event' }).first().click();

    await expect(page).toHaveURL(`/login?return=${encodeURIComponent(`/events/${eventId(LADDER)}?join=1`)}`);
});

test('the old leaderboard address lands on the participants page, ranking included', async ({ page }) => {
    await page.goto(`/events/${eventId(LADDER)}/leaderboard`);

    await expect(page).toHaveURL(new RegExp(`/events/${eventId(LADDER)}/participants$`));
    await expect(page.getByRole('heading', { name: 'Participants' })).toBeVisible();
    await expect(page.locator('#leaderboard')).toContainText('Leaderboard');
});

test('joining, leaving and joining again', async ({ as }) => {
    const page = await as('creator');

    await page.goto(`/events/${eventId(LADDER)}`);
    await hydrated(page);

    await page.getByRole('button', { name: 'Join event' }).first().click();
    await offersLeave(page);

    await page.getByRole('link', { name: /^\d+ players?$/ }).click();
    await expect(page.getByText('Creator', { exact: true }).first()).toBeVisible();

    await page.goto(`/events/${eventId(LADDER)}`);
    await hydrated(page);
    await leaveEvent(page);

    const confirm = page.getByRole('dialog').getByRole('button', { name: /leave/i });

    if (await confirm.isVisible().catch(() => false)) await confirm.click();

    await expect(page.getByRole('button', { name: 'Join event' }).first()).toBeVisible();
});

test('a claim reaches the host, and the player can roll once it is approved', async ({ as }) => {
    const player = await as('member');
    const host = await as('owner');

    await player.goto(`/events/${eventId(LADDER)}`);
    await hydrated(player);

    await player.getByRole('button', { name: 'Join event' }).first().click();
    await offersLeave(player);

    await player.getByRole('button', { name: 'Mark as complete' }).click();
    await player.getByLabel('Screenshot link').fill('https://i.imgur.com/e2e.png');
    await player.getByRole('button', { name: 'Submit claim' }).click();

    await expect(player.getByText('Claim submitted for review').first()).toBeVisible();

    // The host, on their own page, is told there is something to check.
    await host.goto(`/events/${eventId(LADDER)}`);
    await hydrated(host);

    await host.getByRole('link', { name: 'Review claims' }).click();
    await expect(host).toHaveURL(new RegExp(`/events/${eventId(LADDER)}/progress$`));
    await host.getByRole('button', { name: /^Review the open claims of/ }).click();
    await host.getByRole('dialog').getByRole('button', { name: 'Approve' }).first().click();
    await expect(host.getByText('Claim approved').first()).toBeVisible();

    // And the player can now move.
    await player.reload();
    await hydrated(player);

    const before = position('e2e_member');

    // The real die: the forced-roll grid is for local admins only.
    await player.getByRole('button', { name: 'Click to roll' }).click();

    await expect.poll(() => position('e2e_member')).not.toBe(before);
});

test('a host sees a claim on the progress page and approves it there', async ({ as }) => {
    const player = await as('creator');
    const host = await as('owner');

    await player.goto(`/events/${eventId(LADDER)}`);
    await hydrated(player);
    await player.getByRole('button', { name: 'Join event' }).first().click();
    await offersLeave(player);
    await player.getByRole('button', { name: 'Mark as complete' }).click();
    await player.getByLabel('Screenshot link').fill('https://i.imgur.com/e2e.png');
    await player.getByRole('button', { name: 'Submit claim' }).click();
    await expect(player.getByText('Claim submitted for review').first()).toBeVisible();

    await host.goto(`/events/${eventId(LADDER)}`);
    await hydrated(host);
    await host.getByRole('button', { name: 'Manage', exact: true }).click();
    await host.getByRole('menuitem', { name: /^Player progress/ }).click();
    await expect(host).toHaveURL(new RegExp(`/events/${eventId(LADDER)}/progress$`));

    const row = host.locator('[data-progress-row]').filter({ hasText: 'Creator' });
    await expect(row).toContainText('1 of 25');

    // An admin who does not host may look, and leaves the claim to the host.
    const admin = await as('admin');
    await admin.goto(`/events/${eventId(LADDER)}`);
    await hydrated(admin);
    await admin.getByRole('button', { name: 'More actions' }).click();
    await admin.getByRole('menuitem', { name: 'Player progress' }).click();
    const seen = admin.locator('[data-progress-row]').filter({ hasText: 'Creator' });
    await expect(seen).toContainText('Waiting for review');
    await expect(seen.getByRole('button', { name: /^Review/ })).toHaveCount(0);

    await row.getByRole('button', { name: 'Review the open claims of Creator' }).click();
    await host.getByRole('dialog').getByRole('button', { name: 'Approve' }).click();

    await expect(row).toContainText('Can roll');
    await expect(host.getByRole('dialog')).toHaveCount(0);
});

test('a host removes a player from the participants page, and the player is out', async ({ as }) => {
    const player = await as('creator');
    const host = await as('owner');

    await player.goto(`/events/${eventId(LADDER)}`);
    await hydrated(player);

    const join = player.getByRole('button', { name: 'Join event' }).first();
    if (await join.isVisible().catch(() => false)) {
        await join.click();
        await offersLeave(player);
    }

    await host.goto(`/events/${eventId(LADDER)}/participants`);
    await hydrated(host);

    await host.getByRole('button', { name: 'Remove Creator from this event' }).click();
    await host.getByRole('dialog').getByRole('button', { name: 'Remove' }).click();
    await expect(host.getByText('Creator was removed from the event.').first()).toBeVisible();
    await expect(host.getByRole('button', { name: 'Remove Creator from this event' })).toHaveCount(0);

    await player.reload();
    await hydrated(player);
    await expect(player.getByRole('button', { name: 'Join event' }).first()).toBeVisible();
});
