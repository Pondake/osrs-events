import { createHash } from 'node:crypto';
import { createServer } from 'node:http';
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { extname, join, resolve } from 'node:path';
import { chromium } from '@playwright/test';

const ROOT = resolve(import.meta.dirname, '../..');
const SCENES = { battleship: 'battleship', bingo: 'bingo', snakes: 'snakes-ladders', 'ge-skill': 'skill-race', 'ge-drop': 'drop-race' };
const wanted = process.argv.slice(2).length ? process.argv.slice(2) : Object.keys(SCENES);

// Module scripts need http, not file://.
const types = { '.js': 'text/javascript', '.html': 'text/html', '.woff2': 'font/woff2', '.ttf': 'font/ttf' };
const server = createServer(async (req, res) => {
    const path = decodeURIComponent(new URL(req.url, 'http://x').pathname);
    const file = /^\/(node_modules|resources)\//.test(path) ? join(ROOT, path) : join(import.meta.dirname, path);
    const body = await readFile(file).catch(() => null);
    if (!body) return res.writeHead(404).end();
    res.writeHead(200, { 'content-type': types[extname(file)] ?? 'application/octet-stream' }).end(body);
}).listen(0);
const port = server.address().port;

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM || undefined, args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
await mkdir(join(ROOT, 'public/images/formats'), { recursive: true });
for (const scene of wanted) {
    const page = await browser.newPage();
    page.on('pageerror', (e) => console.error(scene, e.message));
    await page.goto(`http://127.0.0.1:${port}/harness.html?scene=${scene}`);
    const data = await page.waitForFunction(() => window.result, null, { timeout: 60000 }).then((h) => h.jsonValue());
    const bytes = Buffer.from(data.split(',')[1], 'base64');
    const name = `${SCENES[scene]}-${createHash('md5').update(bytes).digest('hex').slice(0, 8)}.webp`;
    await writeFile(join(ROOT, 'public/images/formats', name), bytes);
    console.log(`/images/formats/${name}`);
    await page.close();
}
await browser.close();
server.close();
