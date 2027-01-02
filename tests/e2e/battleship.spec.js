import { test, expect, hydrated } from './fixtures.js';
import { artisan } from './support/artisan.js';
import { editAnyway } from './support/quickFill.js';
import { measure } from './support/pages.js';
import { clearThrottles, eventId, query, resetBattle, resetEvent, resetSettings, run } from './support/db.js';

/**
 * A battle as the three people it needs: the captain who fires, the captain
 * who is fired at, and the host who checks. The seeded battle has both fleets
 * on A1-D1, A2-C2, A3-C3 and A4-B4.
 */
const BATTLE = 'E2E Battle';
const SETUP = 'E2E Battle setup';

test.beforeEach(() => {
    clearThrottles();
    resetBattle(BATTLE);
    resetBattle(SETUP, { setup: true });
});

test.afterAll(() => {
    resetSettings();
    resetEvent(BATTLE);
    resetBattle(BATTLE);
    resetBattle(SETUP, { setup: true });
});

function adminsOnly() {
    run("INSERT OR REPLACE INTO settings (key, value, created_at, updated_at) VALUES ('battleship_mode', '\"admins\"', datetime('now'), datetime('now'))");
    clearThrottles();
}

async function open(page, title) {
    await page.goto(`/events/${eventId(title)}`);
    await hydrated(page);
}

const enemySquare = (page, name) => page.locator(`[data-sea="far"] [data-square="${name}"]`);
const ownSquare = (page, name) => page.locator(`[data-sea="near"] [data-square="${name}"]`);
const panel = (page) => page.locator('[data-square-panel]');

async function claim(page, name) {
    await enemySquare(page, name).click();
    await panel(page).getByRole('button', { name: 'Claim this task' }).click();
    await panel(page).getByLabel('Screenshot link').fill('https://i.imgur.com/e2e.png');
    await panel(page).getByRole('button', { name: 'Claim and fire' }).click();
    await expect(panel(page).getByText('Shot in the air')).toBeVisible();
}

/** An approved shot, straight into the database. */
function land(square, team, title = BATTLE) {
    const position = square.charCodeAt(0) - 65 + (Number(square.slice(1)) - 1) * 8;
    run(
        `INSERT INTO battle_shots (id, battle_square_id, team_id, status, completed_via, is_free, claimed_at, created_at, updated_at)
         SELECT lower(hex(randomblob(16))), s.id, t.id, 'APPROVED', 'MANUAL', 0, datetime('now'), datetime('now'), datetime('now')
         FROM battle_squares s JOIN battle_seas b ON b.id = s.battle_sea_id, teams t
         WHERE b.event_id = ? AND s.position = ? AND t.name = ?`,
        [eventId(title), position, team],
    );
}

test('a claim is a shot in the air until the host approves it, and then both sides see it land', async ({ as }) => {
    const red = await as('red');
    const blue = await as('blue');
    const host = await as('owner');

    await open(red, BATTLE);
    await expect(red.getByText('Your team', { exact: true })).toBeVisible();
    await expect(red.getByText('Opponent', { exact: true })).toBeVisible();

    await enemySquare(red, 'A1').click();
    await panel(red).getByRole('button', { name: 'Claim this task' }).click();
    await panel(red).getByRole('button', { name: 'Claim and fire' }).click();
    await expect(panel(red).getByText('Add a link to your screenshot.')).toBeVisible();
    await panel(red).getByLabel('Screenshot link').fill('no link');
    await panel(red).getByRole('button', { name: 'Claim and fire' }).click();
    await expect(panel(red).getByText('That is not a link.')).toBeVisible();

    await panel(red).getByRole('button', { name: 'Cancel' }).click();
    await claim(red, 'A1');

    await open(host, BATTLE);
    await host.getByRole('button', { name: 'Review claims' }).first().click();
    const dialog = host.getByRole('dialog');
    await expect(dialog.getByText('A1')).toBeVisible();
    await dialog.getByRole('button', { name: 'Approve' }).click();
    await expect(dialog.getByText('Nothing waiting for review')).toBeVisible();
    await expect(host.getByText('Hit!').first()).toBeVisible();

    await open(red, BATTLE);
    await expect(enemySquare(red, 'A1')).toHaveAttribute('data-result', 'HIT');
    await open(blue, BATTLE);
    await expect(ownSquare(blue, 'A1')).toHaveAttribute('data-result', 'HIT');
});

test('a rejected claim says why and leaves the square open', async ({ as }) => {
    const red = await as('red');
    const host = await as('owner');

    await open(red, BATTLE);
    await claim(red, 'H8');

    await open(host, BATTLE);
    await host.getByRole('button', { name: 'Review claims' }).first().click();
    await host.getByRole('dialog').getByRole('textbox').fill('No name in view');
    await host.getByRole('dialog').getByRole('button', { name: 'Reject' }).click();
    await expect(host.getByRole('dialog').getByText('Nothing waiting for review')).toBeVisible();

    await open(red, BATTLE);
    await enemySquare(red, 'H8').click();
    await expect(panel(red).getByText('Claim rejected')).toBeVisible();
    await expect(panel(red).getByText('No name in view')).toBeVisible();
    await claim(red, 'H8');
    await panel(red).getByRole('button', { name: 'Withdraw claim' }).click();
    await expect(panel(red).getByRole('button', { name: 'Claim this task' })).toBeVisible();
});

test('nobody but the captain fires a free shot, and it asks first', async ({ as }) => {
    for (const square of ['A6', 'B6', 'C6', 'D6', 'E6', 'F6', 'G6', 'H6', 'A7', 'B7']) land(square, 'E2E Red Tide');

    const red = await as('red');
    const id = query("SELECT id FROM teams WHERE name = 'E2E Red Tide'")[0].id;

    try {
        run("UPDATE team_members SET role = 'MEMBER' WHERE team_id = ?", [id]);
        await open(red, BATTLE);
        await enemySquare(red, 'A4').click();
        await expect(panel(red).getByText('Your captain can fire it.')).toBeVisible();
        await expect(panel(red).getByRole('button', { name: 'Fire free shot' })).toHaveCount(0);
    } finally {
        run("UPDATE team_members SET role = 'OWNER' WHERE team_id = ?", [id]);
    }

    await open(red, BATTLE);
    await enemySquare(red, 'A4').click();
    await panel(red).getByRole('button', { name: 'Fire free shot' }).click();
    await panel(red).getByRole('button', { name: 'Fire at A4' }).click();
    await expect(enemySquare(red, 'A4')).toHaveAttribute('data-result', 'HIT');
});

test('a sunk ship shows itself to everybody, a floating one to nobody else', async ({ as, page }) => {
    for (const square of ['A4', 'B4', 'A1']) land(square, 'E2E Red Tide');

    await open(page, BATTLE);
    await expect(page.locator('[data-ship]')).toHaveCount(1);
    await expect(page.getByText('3 of 4 ships afloat')).toBeVisible();
    await expect(page.getByText('Raft sunk')).toBeVisible();

    const blue = await as('blue');
    await open(blue, BATTLE);
    await expect(blue.locator('[data-sea="near"] [data-ship]')).toHaveCount(4);
    await expect(blue.locator('[data-sea="far"] [data-ship]')).toHaveCount(0);
});

test('the last hit ends the battle, names the winner and shows both fleets', async ({ as }) => {
    for (const square of ['A1', 'B1', 'C1', 'D1', 'A2', 'B2', 'C2', 'A3', 'B3', 'C3', 'A4']) land(square, 'E2E Red Tide');

    const red = await as('red');
    const host = await as('owner');

    await open(red, BATTLE);
    await claim(red, 'B4');
    await open(host, BATTLE);
    await host.getByRole('button', { name: 'Review claims' }).first().click();
    await host.getByRole('dialog').getByRole('button', { name: 'Approve' }).click();
    // The queue empties before the server has answered; the toast comes after.
    await expect(host.getByText('Hit! Raft sunk').first()).toBeVisible();

    const blue = await as('blue');
    await open(blue, BATTLE);
    await expect(blue.getByRole('heading', { name: 'E2E Red Tide' })).toBeVisible();
    await expect(blue.locator('[data-sea="far"] [data-ship]')).toHaveCount(4);

    await open(red, BATTLE);
    await enemySquare(red, 'H8').click();
    await expect(panel(red).getByRole('button', { name: 'Claim this task' })).toHaveCount(0);
});

test('when time runs out the winner is the team ahead, and the page says on what', async ({ as }) => {
    for (const square of ['A4', 'B4']) land(square, 'E2E Red Tide');
    for (const square of ['A1', 'B1', 'C1']) land(square, 'E2E Blue Anchor');
    const id = eventId(BATTLE);
    const [{ end }] = query('SELECT end_date AS end FROM events WHERE id = ?', [id]);
    run("UPDATE events SET end_date = datetime('now', '-1 minute') WHERE id = ?", [id]);

    try {
        const blue = await as('blue');
        await open(blue, BATTLE);
        await expect(blue.getByRole('heading', { name: 'E2E Red Tide' })).toBeVisible();
        await expect(blue.getByText('Time ran out')).toBeVisible();
        const score = blue.locator('[data-winner-score]');
        await expect(score).toContainText('1 - 0');
        await expect(score).toContainText('2 - 3');
        await expect(blue.getByText('board still open')).toHaveCount(0);

        run("DELETE FROM battle_shots WHERE battle_square_id IN (SELECT s.id FROM battle_squares s JOIN battle_seas b ON b.id = s.battle_sea_id WHERE b.event_id = ?)", [id]);
        await blue.reload();
        await expect(blue.getByText('The battle ended in a draw')).toBeVisible();
    } finally {
        run('UPDATE events SET end_date = ? WHERE id = ?', [end, id]);
    }
});

test('a captain places, turns, moves and locks the fleet', async ({ as }) => {
    const red = await as('red');

    await open(red, SETUP);

    const sea = red.locator('[data-fleet-placer]');
    const ship = (name) => sea.locator(`[data-ship="${name}"]`);
    const harbour = (name) => sea.locator(`[data-harbour="${name}"]`);
    const place = (name) => sea.locator(`[data-place="${name}"]`);
    const lock = sea.getByRole('button', { name: 'Lock fleet' });

    await expect(red.locator('[data-starts]')).toContainText(/Battle starts\s*in 2 days/);
    await expect(sea.getByRole('status')).toContainText(/until the battle starts on \d+ \w+/);

    await lock.click();
    await expect(sea.getByRole('alert')).toContainText('Still to place: Sloop, Skiff, Longboat and Raft.');

    await harbour('SLOOP').click();
    await place('A1').click();
    await expect(ship('SLOOP')).toHaveAttribute('aria-label', 'Sloop, At A1');

    await sea.getByRole('button', { name: 'Move left' }).click({ force: true });
    await expect(sea.getByRole('status')).toContainText('The Sloop would stick out of the sea there.');
    await sea.getByRole('button', { name: 'Rotate' }).click();
    const box = await ship('SLOOP').boundingBox();
    expect(box.height).toBeGreaterThan(box.width * 3);

    // Dragging one onto the other is refused, and says so.
    await harbour('RAFT').dragTo(ship('SLOOP'));
    await expect(sea.getByRole('status')).toContainText('The Raft would overlap the Sloop there.');
    await harbour('RAFT').dragTo(place('E5'));
    await expect(ship('RAFT')).toHaveCount(1);

    await ship('RAFT').press('r');
    await ship('RAFT').press('Delete');
    await expect(ship('RAFT')).toHaveCount(0);
    await sea.getByRole('button', { name: 'Undo' }).click();
    await expect(ship('RAFT')).toHaveCount(1);

    // Kept as a draft without anybody pressing save.
    await expect(sea.getByText('Fleet saved')).toBeVisible();
    await red.reload();
    await hydrated(red);
    await expect(sea.locator('[data-ship]')).toHaveCount(2);

    await sea.getByRole('button', { name: 'Random' }).click();
    await expect(sea.locator('[data-ship]')).toHaveCount(4);
    await lock.click();
    await expect(sea.getByRole('button', { name: 'Change fleet' })).toBeVisible();
    await expect(red.getByText('Fleet ready')).toBeVisible();

    await expect(sea.getByRole('status')).toContainText(/locked in\. You can change it until the battle starts on \d+ \w+/);
    await ship('RAFT').hover();
    await expect(red.getByRole('tooltip')).toContainText('Locked in. Press Change fleet to move it.');
    await sea.getByRole('button', { name: 'Change fleet' }).click();
    await expect(lock).toBeVisible();
    await ship('RAFT').hover();
    await expect(sea.getByRole('button', { name: 'Rotate' })).toBeVisible();
    await expect(red.getByRole('tooltip')).toHaveCount(0);
    await lock.click();

    const blue = await as('blue');
    await open(blue, SETUP);
    await expect(blue.locator('[data-ship]')).toHaveCount(0);
    await expect(blue.getByText('Fleet ready')).toBeVisible();
});

test('a host starts the battle early, and is told whose fleet is not ready', async ({ as }) => {
    const host = await as('owner');
    await open(host, SETUP);
    await host.getByRole('button', { name: 'Start now' }).click();
    const confirm = host.locator('[data-start-battle]');
    await expect(confirm).toContainText('Both teams are still placing their fleet.');
    await confirm.getByRole('button', { name: 'Start battle' }).click();
    await expect(host.getByText('The battle has started', { exact: true })).toBeVisible();
    await expect(host.locator('[data-sea="far"]')).toBeVisible();
    await expect(host.getByRole('button', { name: 'Start now' })).toHaveCount(0);

    const red = await as('red');
    await open(red, SETUP);
    await expect(red.locator('[data-sea="near"] [data-square]').first()).toBeVisible();
    await expect(red.getByRole('button', { name: 'Start now' })).toHaveCount(0);

    // Said once: closing it is for good.
    const late = red.locator('[data-random-fleet]');
    await expect(late).toContainText('These ships were placed at random when the battle started: Sloop, Skiff, Longboat and Raft.');
    await late.getByRole('button').click();
    await expect(late).toHaveCount(0);
    await red.reload();
    await hydrated(red);
    await expect(late).toHaveCount(0);
});

test('a task is changed on the sea itself, by the host and by a warned admin, until a team fires at it', async ({ as }) => {
    const restore = () => run(
        `UPDATE battle_squares SET title_override = 'Task ' || (position + 1), task_id = NULL
         WHERE battle_sea_id IN (SELECT id FROM battle_seas WHERE event_id = ?)`,
        [eventId(BATTLE)],
    );

    land('H8', 'E2E Red Tide');
    try {
        for (const seat of ['owner', 'admin']) {
            const page = await as(seat);
            await page.route('**/wiki/search*', (route) => route.fulfill({ json: { results: [] } }));
            await open(page, BATTLE);
            await enemySquare(page, 'F6').click();
            await panel(page).getByRole('button', { name: 'Edit' }).click();
            if (seat === 'admin') await editAnyway(page);
            const editor = page.getByRole('dialog', { name: 'F6' });
            await editor.getByLabel('Title').fill(`Changed by ${seat}`);
            await editor.getByRole('button', { name: 'Save', exact: true }).click();
            await expect(panel(page)).toContainText(`Changed by ${seat}`);

            await enemySquare(page, 'G6').click({ button: 'right' });
            await expect(page.getByRole('dialog', { name: 'G6' })).toBeVisible();
            await page.keyboard.press('Escape');

            await enemySquare(page, 'H8').click();
            await expect(panel(page)).toContainText('Task 64');
            await expect(panel(page).getByRole('button', { name: 'Edit' })).toHaveCount(0);
        }

        const red = await as('red');
        await open(red, BATTLE);
        await enemySquare(red, 'F6').click();
        await expect(panel(red)).toContainText('Changed by admin');
        await expect(panel(red).getByRole('button', { name: 'Edit' })).toHaveCount(0);
    } finally {
        restore();
    }
});

test('an admin reads a task before the start and only then changes it, without the buttons of the host', async ({ as }) => {
    const admin = await as('admin');
    await open(admin, SETUP);
    await expect(admin.getByRole('button', { name: 'Edit tasks' })).toHaveCount(0);
    await admin.locator('[data-task-board] [data-square="A1"]').click();

    const task = admin.getByRole('dialog', { name: 'Task 1', exact: true });
    await expect(task).toContainText(/Task \d+/);
    await expect(task.getByLabel('Title')).toHaveCount(0);
    await task.getByRole('button', { name: 'Edit', exact: true }).click();
    await editAnyway(admin);
    await expect(admin.getByRole('dialog', { name: 'Task 1', exact: true }).getByLabel('Title')).toHaveValue(/^Task \d+$/);
});

test('an admin sees both fleets only after the spoiler warning', async ({ as }) => {
    const admin = await as('admin');
    await open(admin, BATTLE);
    await admin.getByRole('button', { name: 'Show both fleets' }).click();
    const dialog = admin.getByRole('dialog');
    await expect(dialog).toContainText('Only look to debug a problem.');
    await expect(dialog.locator('[data-ship]')).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Show the fleets' }).click();
    await expect(dialog.locator('[data-ship]')).toHaveCount(8);

    const host = await as('owner');
    await open(host, BATTLE);
    await expect(host.getByRole('button', { name: 'Show both fleets' })).toHaveCount(0);
});

test('a host who plays along has the tasks beside the fleet', async ({ as }) => {
    const id = eventId(SETUP);
    const [{ team }] = query("SELECT id AS team FROM teams WHERE name = 'E2E Red Tide'");
    const [{ owner }] = query("SELECT id AS owner FROM users WHERE discord_username = 'e2e_owner'");
    const square = '(SELECT s.id FROM battle_squares s JOIN battle_seas b ON b.id = s.battle_sea_id WHERE b.event_id = ? AND s.position = 2)';
    run("INSERT INTO team_members (id, team_id, user_id, role) VALUES ('e2e-playing-host', ?, ?, 'MANAGER')", [team, owner]);
    run(`UPDATE battle_squares SET title_override = NULL WHERE id = ${square}`, [id]);

    try {
        const host = await as('owner');
        await open(host, SETUP);

        const board = host.locator('[data-task-board]');
        await expect(board.getByText('63 of 64 tasks')).toBeVisible();
        await board.getByRole('button', { name: 'Task 3: No task' }).click();
        await host.getByRole('dialog', { name: 'Task 3' }).getByRole('combobox').fill('Bake a cake');
        await host.getByRole('option', { name: /Bake a cake/ }).last().click();
        await host.getByRole('dialog', { name: 'Task 3' }).getByRole('button', { name: 'Save' }).click();
        await expect(board.getByText('64 of 64 tasks')).toBeVisible();
        await expect.poll(() => query(`SELECT title_override AS title FROM battle_squares WHERE id = ${square}`, [id])[0].title).toBe('Bake a cake');

        await host.getByRole('button', { name: 'Your fleet' }).click();
        await expect(host.locator('[data-fleet-placer]')).toBeVisible();
        await expect(board).toHaveCount(0);
    } finally {
        run("DELETE FROM team_members WHERE id = 'e2e-playing-host'");
        run(`UPDATE battle_squares SET title_override = 'Task 3' WHERE id = ${square}`, [id]);
    }
});

test('at the start an unfinished fleet is completed and the tasks appear', async ({ as }) => {
    run("UPDATE events SET start_date = datetime('now', '-1 minute') WHERE id = ?", [eventId(SETUP)]);
    artisan('battleship:start-due');

    const red = await as('red');
    await open(red, SETUP);
    await expect(red.locator('[data-sea="near"] [data-ship]')).toHaveCount(4);
    await enemySquare(red, 'D5').click();
    await expect(panel(red).getByText(/^Task \d+$/)).toBeVisible();
});

test('the task list finds a task, points at its square and puts squares beside a hit first', async ({ as }) => {
    land('A1', 'E2E Red Tide');

    const red = await as('red');
    await open(red, BATTLE);
    const list = red.locator('[data-task-list]');

    await expect(list.getByRole('heading', { name: 'Next to a hit' })).toBeVisible();
    await expect(list.locator('[data-task]').first()).toHaveAttribute('data-task', /^(A2|B1)$/);
    await expect(list.locator('[data-task="A1"]')).toHaveCount(0);

    await list.getByRole('searchbox').fill('h8');
    await expect(list.locator('[data-task]')).toHaveCount(1);
    await list.locator('[data-task="H8"]').click();
    await expect(enemySquare(red, 'H8')).toHaveAttribute('aria-pressed', 'true');
    await panel(red).getByRole('button', { name: 'All tasks' }).click();
    await expect(list.getByRole('searchbox')).toHaveValue('h8');
});

test('a full battle offers Join only to members of the two teams', async ({ as }) => {
    const creator = await as('creator');
    await open(creator, BATTLE);
    await expect(creator.getByRole('link', { name: 'Participants' })).toBeVisible();
    await expect(creator.getByRole('button', { name: 'Join event' })).toHaveCount(0);
});

test('a visitor without an account sees no Join on a full battle, and both teams by name', async ({ page: guest }) => {
    await guest.setViewportSize({ width: 375, height: 740 });
    await open(guest, BATTLE);
    await expect(guest.getByRole('link', { name: 'Participants' })).toBeVisible();
    await expect(guest.getByRole('link', { name: 'Join event' })).toHaveCount(0);

    const tabs = guest.getByRole('group', { name: 'Teams', exact: true });
    await expect(tabs.getByRole('button', { name: 'E2E Red Tide', exact: true })).toBeVisible();
    await expect(tabs.getByRole('button', { name: 'E2E Blue Anchor', exact: true })).toBeVisible();
});

test('on a phone the task opens under the sea, and the two seas are tabs', async ({ as }) => {
    land('C1', 'E2E Blue Anchor');

    const red = await as('red');
    await red.setViewportSize({ width: 375, height: 740 });
    await open(red, BATTLE);

    await enemySquare(red, 'E8').click();
    const button = panel(red).getByRole('button', { name: 'Claim this task' });
    await expect(button).toBeInViewport({ ratio: 1 });
    await expect(enemySquare(red, 'A1')).toBeInViewport();
    const square = await enemySquare(red, 'E8').boundingBox();
    const task = await panel(red).boundingBox();
    expect(square.y + square.height).toBeLessThanOrEqual(task.y + 1);

    await panel(red).getByRole('button', { name: 'All tasks' }).click();
    await red.getByRole('button', { name: 'Your waters' }).click();
    await expect(red.locator('[data-sea="near-tab"] [data-square="C1"]')).toHaveAttribute('data-result', 'HIT');
    await expect(enemySquare(red, 'E8')).toBeHidden();
});

test('an admin creates a battle and fills it, and nobody else is offered the type', async ({ as }) => {
    adminsOnly();
    const creator = await as('creator');
    await creator.goto('/my-events');
    await hydrated(creator);
    await creator.getByRole('button', { name: 'Create Event' }).first().click();
    await creator.getByRole('dialog').getByRole('button', { name: 'Start from scratch' }).click();
    await expect(creator.getByRole('dialog').getByRole('button', { name: /^Bingo/ })).toBeVisible();
    await expect(creator.getByRole('dialog').getByRole('button', { name: /^Battleship/ })).toHaveCount(0);

    const admin = await as('admin');
    await admin.goto('/my-events');
    await hydrated(admin);
    await admin.getByRole('button', { name: 'Create Event' }).first().click();
    const dialog = admin.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Start from scratch' }).click();
    await dialog.getByRole('button', { name: /^Battleship/ }).click();
    await dialog.getByRole('button', { name: 'Next' }).click();
    await dialog.getByRole('textbox', { name: 'Title' }).fill('E2E Made battle');
    await expect(dialog.getByText('Captains place their fleet before the start')).toBeVisible();
    await dialog.getByRole('button', { name: 'Next' }).click();
    await expect(dialog.getByText('Every team hides four ships')).toBeVisible();
    await expect(dialog.getByText('Solo', { exact: true })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Next' }).click();
    await expect(dialog.getByText('Host approves claims')).toBeVisible();
    await dialog.getByRole('button', { name: 'Next' }).click();
    await dialog.getByRole('button', { name: 'Next' }).click();
    await expect(dialog.getByText('Optional: pick the two teams now')).toBeVisible();
    await dialog.locator('[data-team-place="1"]').getByRole('combobox').click();
    await admin.getByRole('option', { name: /^E2E Blue Anchor/ }).click();
    await expect(dialog.locator('[data-team-place="1"]')).toContainText('E2E Blue Anchor');
    await dialog.locator('[data-team-place="2"]').getByRole('combobox').click();
    await expect(admin.getByRole('option', { name: /^E2E Blue Anchor/ })).toHaveCount(0);
    await admin.getByRole('option', { name: /^E2E Red Tide/ }).click();
    await expect(dialog.getByText('Another clan can take an open place')).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Remove E2E Blue Anchor' }).click();
    await expect(dialog.locator('[data-team-place="1"]')).toContainText('E2E Red Tide');
    await dialog.locator('[data-team-place="2"]').getByRole('combobox').click();
    await admin.getByRole('option', { name: 'Create team' }).click();
    const newTeam = admin.getByRole('dialog', { name: 'Create team' });
    await newTeam.getByRole('button', { name: 'Cancel' }).click();
    await dialog.locator('[data-team-place="2"]').getByRole('combobox').click();
    await admin.getByRole('option', { name: 'Create team' }).click();
    await newTeam.getByRole('textbox').first().fill('E2E Fresh Crew');
    await newTeam.getByRole('button', { name: 'Create', exact: true }).click();
    await expect(newTeam).toHaveCount(0);
    await expect(dialog.locator('[data-team-place="2"]')).toContainText('E2E Fresh Crew');
    await dialog.getByRole('button', { name: 'Remove E2E Fresh Crew' }).click();
    await dialog.getByRole('button', { name: 'Create event' }).click();

    await expect(admin.getByRole('dialog', { name: 'Tasks on the sea' })).toBeVisible();
    await admin.getByRole('dialog').getByRole('button', { name: 'Done' }).click();
    await expect(admin.getByText('Fill the sea with tasks')).toBeVisible();
    await expect(admin.getByText('Waiting for a second team')).toBeVisible();
    await admin.getByRole('button', { name: 'Pick teams' }).click();
    const second = admin.getByRole('dialog').locator('[data-team-place="2"]');
    await second.getByRole('combobox').click();
    await admin.getByRole('option', { name: /^E2E Blue Anchor/ }).click();
    await expect(second).toContainText('E2E Blue Anchor');
    expect(query("SELECT start_date > datetime('now') AS later FROM events WHERE title = 'E2E Made battle'")[0].later).toBe(1);

    run("DELETE FROM events WHERE title = 'E2E Made battle'");
    run("DELETE FROM teams WHERE name = 'E2E Fresh Crew'");
});

test.describe('live', () => {
    test.use({ stream: 'live' });

    test('a shot lands on the other side without a reload', async ({ as }) => {
        const blue = await as('blue');
        await open(blue, BATTLE);
        await expect(ownSquare(blue, 'C1')).not.toHaveAttribute('data-result', /./);

        const red = await as('red');
        await open(red, BATTLE);
        land('C1', 'E2E Red Tide');

        await expect(ownSquare(blue, 'C1')).toHaveAttribute('data-result', 'HIT', { timeout: 15_000 });
        await expect(enemySquare(red, 'C1')).toHaveAttribute('data-result', 'HIT', { timeout: 15_000 });
    });
});

test('the guide shows up everywhere once Battleship is open to every host', async ({ page, watcher }) => {
    adminsOnly();
    watcher.allow(404, /osrs-battleship/);
    expect((await page.goto('/osrs-battleship')).status()).toBe(404);
    await page.goto('/osrs-event-ideas');
    await expect(page.locator('a[href="/osrs-battleship"]')).toHaveCount(0);

    try {
        resetSettings();

        for (const path of ['/', '/osrs-event-ideas', '/osrs-bingo']) {
            await page.goto(path);
            await hydrated(page);
            await expect(page.locator('main a[href="/osrs-battleship"]').first(), path).toBeVisible();
        }

        await page.goto('/osrs-battleship');
        await hydrated(page);
        await expect(page.getByRole('heading', { level: 1, name: 'OSRS Battleship' })).toBeVisible();
        await page.getByRole('button', { name: 'Pause the example' }).click();
        await expect(page.getByRole('button', { name: 'Play the example' })).toBeVisible();

        await page.setViewportSize({ width: 375, height: 800 });
        const { overflow, under44 } = await page.evaluate(measure);
        expect(overflow).toBeLessThanOrEqual(0);
        expect(under44).toEqual([]);
    } finally {
        resetSettings();
    }
});
