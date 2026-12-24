// A host fills an empty board (`board`) or bingo card (`card`), start to finish.
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import path from 'node:path';

const REPO = path.resolve(path.dirname(new URL(import.meta.url).pathname).replace(/^\/([A-Za-z]:)/, '$1'), '../../..');
const HERE = path.dirname(new URL(import.meta.url).pathname).replace(/^\/([A-Za-z]:)/, '$1');
const { chromium } = createRequire(REPO + '/package.json')('@playwright/test');
const ORIGIN = 'http://127.0.0.1:9600';
const WHAT = process.argv[2] ?? 'board';
const K = Number(process.env.K ?? 8);
const ZOOM = 2;
const art = (...a) => execFileSync('node', [path.join(HERE, 'art.mjs'), ...a], { cwd: REPO, encoding: 'utf8' });
const id = art('tinker', path.join(HERE, 'seed.php')).match(new RegExp(`${WHAT.toUpperCase()} (\\S+)`))[1];

const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM,
    proxy: process.env.HTTPS_PROXY ? { server: process.env.HTTPS_PROXY, bypass: '127.0.0.1' } : undefined,
});
// Ends just below the board, which keeps the panel inside the picture.
const ctx = await browser.newContext({ viewport: { width: 920, height: 976 }, deviceScaleFactor: ZOOM, colorScheme: 'dark', ignoreHTTPSErrors: true });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && console.log('ERR', m.text()));
await page.goto(art('dev:login-link', 'e2e_owner', `--base=${ORIGIN}`).trim().split('\n').pop().trim());
await page.goto(`${ORIGIN}/events/${id}`);
await page.waitForLoadState('networkidle').catch(() => {});

const tile = (n) => page.locator(`[data-tile-position="${n - 1}"]`);
const panel = page.locator('section[data-quick-fill]').first();
const button = (name) => panel.getByRole('button', { name, exact: true });

await page.evaluate(() => {
    const c = document.createElement('div');
    c.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24"><path d="M4 2l14 10-6.5 1.2L15 21l-3 1.3-3.4-7.7L4 19z" fill="#fff" stroke="#000" stroke-width="1.4" stroke-linejoin="round"/></svg>';
    Object.assign(c.style, { position: 'fixed', left: '-50px', top: '-50px', zIndex: 2147483647, pointerEvents: 'none', transformOrigin: '4px 2px', transition: 'transform 120ms' });
    document.documentElement.appendChild(c);
    addEventListener('pointermove', (e) => { c.style.left = `${e.clientX - 4}px`; c.style.top = `${e.clientY - 2}px`; }, true);
    addEventListener('pointerdown', () => { c.style.transform = 'scale(0.8)'; }, true);
    addEventListener('pointerup', () => { c.style.transform = ''; }, true);
    document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
});
// The bingo setup banner sits outside the picture, and its leaving would move the card.
await page.addStyleTag({ content: '.mb-6.ring-primary\\/60 { display: none !important }' });
const grid = page.locator('[data-tile-scroller]').first();
// More than once: images that arrive late still move the page.
for (let i = 0; i < 3; i++) {
    await grid.evaluate((el) => window.scrollBy({ top: el.getBoundingClientRect().top - 90, behavior: 'instant' }));
    await page.waitForTimeout(1200);
}
const broken = await page.evaluate(() => [...document.querySelectorAll('[data-tile-position] img')].filter((i) => !i.naturalWidth).map((i) => i.src));
if (broken.length) console.log('BROKEN', broken);
const box = await grid.boundingBox();

await page.evaluate((k) => {
    const now = performance.now.bind(performance);
    const base = now();
    performance.now = () => base + (now() - base) / k;
    const raf = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (cb) => raf(() => cb(performance.now()));
    const st = window.setTimeout.bind(window);
    window.setTimeout = (f, ms = 0, ...a) => st(f, ms * k, ...a);
    const si = window.setInterval.bind(window);
    window.setInterval = (f, ms = 0, ...a) => si(f, ms * k, ...a);
}, K);
const cdp = await ctx.newCDPSession(page);
await cdp.send('Animation.enable');
await cdp.send('Animation.setPlaybackRate', { playbackRate: 1 / K });

const out = path.join(HERE, `frames-${WHAT}`);
rmSync(out, { recursive: true, force: true });
mkdirSync(out);
const meta = [];
let capturing = true;
// Beside the board, out of the picture, where it hovers nothing.
const REST = { x: box.x + box.width + 19, y: box.y + box.height * 0.6 };
let mouse = REST;
await page.mouse.move(mouse.x, mouse.y);
const t0 = Date.now() / 1000;
const camera = (async () => {
    while (capturing) {
        const t = Date.now() / 1000;
        const file = `f${String(meta.length).padStart(5, '0')}.jpg`;
        await page.screenshot({ path: path.join(out, file), type: 'jpeg', quality: 92 });
        meta.push({ file, t });
    }
})();

const wait = (ms) => new Promise((r) => setTimeout(r, ms * K));
const marks = {};
const mark = (name) => { marks[name] = (Date.now() / 1000 - t0) / K; console.log(name, marks[name].toFixed(2)); };

async function glide(target, ms = 500) {
    const b = target.boundingBox ? await target.boundingBox() : null;
    const to = b ? { x: b.x + b.width / 2, y: b.y + b.height / 2 } : target;
    const start = Date.now();
    const from = mouse;
    for (let e = 0; e < 1;) {
        e = Math.min(1, (Date.now() - start) / (ms * K));
        const f = e < 0.5 ? 2 * e * e : 1 - (-2 * e + 2) ** 2 / 2;
        await page.mouse.move(from.x + (to.x - from.x) * f, from.y + (to.y - from.y) * f);
        await new Promise((r) => setTimeout(r, 25));
    }
    mouse = to;
}
// The panel glides from tile to tile; a click aims at where it comes to rest.
async function settled(target) {
    await target.waitFor();
    for (let last = null; ;) {
        const at = JSON.stringify(await target.boundingBox());
        if (at === last) return;
        last = at;
        await new Promise((r) => setTimeout(r, 25 * K));
    }
}
async function click(target, ms) {
    await settled(target);
    await glide(target, ms);
    await wait(90);
    await page.mouse.down();
    await wait(90);
    await page.mouse.up();
}
async function drag(piece, target) {
    await glide(button(piece));
    await wait(250);
    await page.mouse.down();
    await wait(120);
    await glide(tile(target), 1100);
    await wait(350);
    await page.mouse.up();
}
async function find(text, title) {
    const field = panel.getByRole('combobox');
    await click(field, 350);
    await field.pressSequentially(text, { delay: 70 * K });
    const hit = panel.getByRole('option', { name: title, exact: true });
    await hit.waitFor({ timeout: 60000 });
    await wait(500);
    await click(hit, 350);
}

const idea = () => panel.locator('.grid-cols-2 button').first();
// The rest in ordinary steps; frames.py plays this part faster.
async function rest(from) {
    mark('fast');
    await click(tile(from), 300);
    for (let left = 25; left; left--) {
        await click(idea(), 160);
        const next = button('Save and next');
        await button('Save').waitFor();
        const more = await next.count();
        await click(more ? next : button('Save'), 160);
        if (!more) break;
        await button('Save').waitFor({ state: 'detached' });
    }
    mark('fastEnd');
}

// What the wiki answers, asked once up front so the recording never waits for it.
const icon = 'https://oldschool.runescape.wiki/images/thumb/Vorkath.png/100px-Vorkath.png';
const task = JSON.parse(art('tinker', '--execute', `echo json_encode(App\\Models\\Task::firstOrCreate(['title' => 'Vorkath'], ['icon_url' => '${icon}', 'wiki_kind' => 'monster'])->only(['id','title','icon_url','wiki_url','wiki_kind']));`).trim().split('\n').pop());
await page.route('**/wiki/search*', (route) => route.fulfill({ json: { results: [
    { page_id: 1, title: 'Vorkath', icon_url: icon },
    { page_id: 2, title: "Vorkath's head", icon_url: 'https://oldschool.runescape.wiki/images/thumb/Vorkath%27s_head_detail.png/100px-Vorkath%27s_head_detail.png' },
] } }));
await page.route('**/wiki/tasks', (route) => route.fulfill({ json: { task } }));

const first = JSON.parse(art('tinker', '--execute', "echo App\\Models\\Task::firstWhere('title', 'Fletch arrows')->toJson();").trim().split('\n').pop());
let asked = false;

// Opens with a task that has a count, and does not offer the one that is searched for next.
await page.route('**/tasks/suggestions', async (route) => {
    const response = await route.fetch();
    const { tasks } = await response.json();
    const others = tasks.filter(({ title }) => !['Vorkath', first.title].includes(title));
    await route.fulfill({ response, json: { tasks: asked ? others : [first, ...others] } });
    asked = true;
});

await wait(700);

if (WHAT === 'board') {
    mark('idea');
    await click(tile(2));
    await panel.waitFor();
    await wait(1100);
    await click(idea());
    await wait(900);
    await click(button('Save and next'), 450);
    mark('search');
    await wait(700);
    await find('vorkath', 'Vorkath');
    await wait(800);
    await click(button('Save'), 450);
    mark('ladder');
    await wait(600);
    await click(tile(4));
    await wait(700);
    await drag('Ladder', 14);
    mark('snake');
    await wait(1000);
    await click(tile(22));
    await wait(700);
    await drag('Snake', 12);
    await wait(1000);
    await rest(5);
} else {
    mark('idea');
    await click(tile(1));
    await panel.waitFor();
    await wait(1100);
    await click(idea());
    await wait(900);
    await click(button('Save and next'), 450);
    mark('search');
    await wait(700);
    await find('vorkath', 'Vorkath');
    await wait(500);
    for (let i = 0; i < 4; i++) {
        await click(button('Increment').last(), i ? 40 : 450);
        await wait(80);
    }
    await wait(500);
    await click(button('Save'), 450);
    mark('free');
    await wait(500);
    await click(tile(13));
    await wait(700);
    await click(panel.getByRole('switch'));
    await wait(600);
    await click(button('Save'), 450);
    await wait(700);
    await rest(3);
}
await wait(400);
await glide(REST, 700);
await wait(1800);
mark('end');
capturing = false;
await camera;
writeFileSync(path.join(HERE, `frames-${WHAT}.json`), JSON.stringify({ t0, box, meta, marks, K, ZOOM }, null, 1));
await browser.close();
console.log('frames', meta.length, 'per second', (meta.length / (meta.at(-1).t - t0) * K).toFixed(1));
