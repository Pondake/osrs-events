import { createHash } from 'node:crypto';
import { createServer } from 'node:http';
import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { extname, join, resolve } from 'node:path';
import { chromium } from '@playwright/test';

const ROOT = resolve(import.meta.dirname, '../..');
const SCENES = { battleship: 'battleship', bingo: 'bingo', snakes: 'snakes-ladders', 'ge-skill': 'skill-race', 'ge-drop': 'drop-race', all: 'all-formats' };
// /about shows this one wider than a card.
const FRAMES = { all: 'w=1536&h=864&zoom=0.89' };
// Link previews: `default` for the site, the rest for the guides. The same scene, pushed right (shift) and
// zoomed out to leave room for the title on the left.
const OG = {
    default: { scene: 'all', shift: 0.36, zoom: 0.83, size: 92, title: 'OSRS Events', line: "Your clan's next event" },
    bingo: { scene: 'bingo', shift: 0.5, zoom: 0.56, size: 112, title: 'Bingo', line: 'Kills, drops and quests on one card. Clear a line with your clan.' },
    'snakes-ladders': { scene: 'snakes', shift: 0.5, zoom: 0.6, size: 76, title: 'Snakes & Ladders', line: 'A task on every tile and a daily roll. Climb the ladders, dodge the snakes.' },
    'skill-race': { scene: 'ge-skill', shift: 0.35, zoom: 0.74, size: 76, title: 'Skill of the Week', line: 'One skill, one week. The XP comes straight from the hiscores.' },
    'drop-race': { scene: 'ge-drop', shift: 0.6, zoom: 0.8, size: 80, title: 'Drop Race', line: 'Pick a boss and race on kill count. Nobody has to post a screenshot.' },
    battleship: { scene: 'battleship', shift: 0.5, zoom: 0.78, size: 84, title: 'Battleship', line: 'Finish a task to fire a shot. Sink their fleet before they sink yours.' },
};
const og = process.argv.includes('--og');
const art = process.argv.includes('--art');
const args = process.argv.slice(2).filter((a) => !a.startsWith('--'));
const wanted = args.length ? args : Object.keys(og ? OG : SCENES);

// Module scripts need http, not file://.
const types = { '.svg': 'image/svg+xml', '.webp': 'image/webp', '.js': 'text/javascript', '.html': 'text/html', '.woff2': 'font/woff2', '.ttf': 'font/ttf' };
const server = createServer(async (req, res) => {
    const path = decodeURIComponent(new URL(req.url, 'http://x').pathname);
    if (shots.has(path)) return res.writeHead(200, { 'content-type': 'image/webp' }).end(shots.get(path));
    const file = /^\/(node_modules|resources)\//.test(path) ? join(ROOT, path) : join(import.meta.dirname, path);
    const body = await readFile(file).catch(() => null);
    if (!body) return res.writeHead(404).end();
    res.writeHead(200, { 'content-type': types[extname(file)] ?? 'application/octet-stream' }).end(body);
}).listen(0);
const port = server.address().port;

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM || undefined, args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
await mkdir(join(ROOT, 'public/images/formats'), { recursive: true });
const shots = new Map();
for (const scene of og || art ? [] : wanted) {
    const page = await browser.newPage();
    page.on('pageerror', (e) => console.error(scene, e.message));
    await page.goto(`http://127.0.0.1:${port}/harness.html?scene=${scene}&${FRAMES[scene] ?? ''}`);
    const data = await page.waitForFunction(() => window.result, null, { timeout: 60000 }).then((h) => h.jsonValue());
    const bytes = Buffer.from(data.split(',')[1], 'base64');
    const name = `${SCENES[scene]}-${createHash('md5').update(bytes).digest('hex').slice(0, 8)}.webp`;
    await writeFile(join(ROOT, 'public/images/formats', name), bytes);
    console.log(`/images/formats/${name}`);
    await page.close();
}

if (og) {
    const MANIFEST = join(ROOT, 'resources/js/og-images.json');
    const OUT = join(ROOT, 'public/images/og');
    const manifest = JSON.parse(await readFile(MANIFEST, 'utf8'));
    const existing = await readdir(OUT);
    for (const name of wanted) {
        const card = OG[name];
        const page = await browser.newPage();
        page.on('pageerror', (e) => console.error(name, e.message));
        await page.goto(`http://127.0.0.1:${port}/harness.html?scene=${card.scene}&w=1200&h=630&shift=${card.shift}&zoom=${card.zoom}`);
        const data = await page.waitForFunction(() => window.result, null, { timeout: 60000 }).then((h) => h.jsonValue());
        shots.set(`/scene-${name}.webp`, Buffer.from(data.split(',')[1], 'base64'));
        await page.setViewportSize({ width: 1200, height: 630 });
        await page.goto(`http://127.0.0.1:${port}/og.html?${new URLSearchParams({ img: `/scene-${name}.webp`, title: card.title, line: card.line, size: card.size })}`);
        await page.waitForFunction(() => window.ready, null, { timeout: 30000 });
        // JPEG: a rendered scene as PNG is around a megabyte, and WhatsApp skips large previews.
        const bytes = await page.screenshot({ type: 'jpeg', quality: 88 });
        const file = `${name}-${createHash('md5').update(bytes).digest('hex').slice(0, 8)}.jpg`;
        for (const old of existing.filter((f) => f !== file && new RegExp(`^${name}-[0-9a-f]{8}\\.(png|jpg)$`).test(f))) await rm(join(OUT, old));
        await writeFile(join(OUT, file), bytes);
        manifest[name] = `/images/og/${file}`;
        console.log(manifest[name]);
        await page.close();
    }
    await writeFile(MANIFEST, `${JSON.stringify(manifest, null, 4)}\n`);
}
// The pictures on event cards, a few at a time.
if (art) {
    const { ITEMS } = await import('../../resources/js/Support/eventArt.js');
    const MANIFEST = join(ROOT, 'resources/js/event-art.json');
    const OUT = join(ROOT, 'public/images/events');
    await mkdir(OUT, { recursive: true });
    const manifest = JSON.parse(await readFile(MANIFEST, 'utf8').catch(() => '{}'));
    const existing = await readdir(OUT);
    const queue = args.length ? [...args] : [...ITEMS];
    const draw = async () => {
        for (let name = queue.shift(); name; name = queue.shift()) {
            const page = await browser.newPage();
            page.on('pageerror', (e) => console.error(name, e.message));
            await page.goto(`http://127.0.0.1:${port}/harness.html?scene=art&item=${name}&w=320&h=320&drawn=0.96`);
            const data = await page.waitForFunction(() => window.result, null, { timeout: 60000 }).then((h) => h.jsonValue());
            const bytes = Buffer.from(data.split(',')[1], 'base64');
            const file = `${name}-${createHash('md5').update(bytes).digest('hex').slice(0, 8)}.webp`;
            for (const old of existing.filter((f) => f !== file && new RegExp(`^${name}-[0-9a-f]{8}\\.webp$`).test(f))) await rm(join(OUT, old));
            await writeFile(join(OUT, file), bytes);
            manifest[name] = `/images/events/${file}`;
            await page.close();
        }
    };
    await Promise.all([draw(), draw(), draw(), draw()]);
    const sorted = Object.fromEntries(ITEMS.filter((name) => manifest[name]).map((name) => [name, manifest[name]]));
    await writeFile(MANIFEST, `${JSON.stringify(sorted, null, 4)}\n`);
    console.log(`${Object.keys(sorted).length} objects`);
}
await browser.close();
server.close();
