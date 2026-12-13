// Stills of Bob's bingo card, one per state, for bingo-encode.py to crossfade.
// Needs the scene from ../bingo/seed.php on the e2e server at E2E_PORT (9600).
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const HERE = path.dirname(new URL(import.meta.url).pathname).replace(/^\/([A-Za-z]:)/, '$1');
const REPO = path.resolve(HERE, '../../..');
const { chromium } = createRequire(REPO + '/package.json')('@playwright/test');
const ORIGIN = `http://127.0.0.1:${process.env.E2E_PORT ?? 9600}`;
const art = (...a) => execFileSync('node', [path.join(HERE, '../bingo/art.mjs'), ...a], { cwd: REPO, encoding: 'utf8' });

// Bob's row 2 (squares 5-9) fills up between the others' claims.
const STEPS = [['hans', 0], ['bob', 6], ['aggie', 19], ['bob', 8], ['duke', 22], ['bob', 7]];

function tinker(php) {
    const file = path.join(os.tmpdir(), `bingo-preview-${process.pid}.php`);
    writeFileSync(file, `<?php
use App\\Models\\BingoCompletion; use App\\Models\\Event; use App\\Models\\User;
$event = Event::where('title', 'Clan Bingo Night')->firstOrFail();
$owner = User::where('discord_username', 'e2e_owner')->firstOrFail();
$square = fn ($p) => $event->bingoCard->squares()->where('position', $p)->firstOrFail();
$user = fn ($u) => User::where('discord_username', 'demo_'.$u)->firstOrFail();
${php}
echo "EVENT {$event->id}\\n";
`);
    return art('tinker', file);
}

const undo = STEPS.map(([u, p]) => `BingoCompletion::where('bingo_square_id', $square(${p})->id)->where('user_id', $user('${u}')->id)->delete();`).join('\n');
const eventId = tinker(undo).match(/EVENT (\S+)/)[1];
const link = art('dev:login-link', 'demo_bob', `--base=${ORIGIN}`).trim().split('\n').pop().trim();

const out = path.join(HERE, 'frames-bingo');
rmSync(out, { recursive: true, force: true });
mkdirSync(out);

const browser = await chromium.launch(process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {});
const ctx = await browser.newContext({ viewport: { width: 1200, height: 1400 }, deviceScaleFactor: 2, colorScheme: 'dark', reducedMotion: 'reduce' });
const page = await ctx.newPage();
await page.goto(link);

async function still(n) {
    await page.goto(`${ORIGIN}/events/${eventId}`);
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.evaluate(() => Promise.all([...document.images].map((img) => img.decode().catch(() => {}))));
    await page.mouse.move(1190, 1390);
    await page.waitForTimeout(400);
    const panel = page.locator('.grid-cols-5').first().locator('xpath=..');
    await panel.screenshot({ path: path.join(out, `s${n}.png`), animations: 'disabled' });
}

await still(0);
for (const [i, [u, p]] of STEPS.entries()) {
    tinker(`BingoCompletion::firstOrCreate(['bingo_square_id' => $square(${p})->id, 'user_id' => $user('${u}')->id],
        ['marked_by' => $user('${u}')->id, 'completed_via' => 'MANUAL', 'status' => 'APPROVED', 'rsn' => $user('${u}')->nickname,
         'reviewed_by' => $owner->id, 'reviewed_at' => now()]);`);
    await still(i + 1);
}
await browser.close();
console.log('stills', STEPS.length + 1);
