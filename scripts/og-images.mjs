/**
 * Renders the link-preview images (og:image) from an HTML template.
 *
 *     node scripts/og-images.mjs
 *     node scripts/og-images.mjs --preview <dir>   also writes each image at 400px wide
 *
 * Writes public/images/og/<name>-<hash>.png per variant and records the paths
 * in resources/js/og-images.json, which useSeoData reads: `default` for every
 * page without its own, the other names for pages that pass `image`.
 *
 * The content hash is in the file name because Discord, X and Reddit cache a
 * preview by its URL for days, and WhatsApp ignores an og:image whose URL has
 * a query string. A changed image gets a new name; an unchanged one keeps its
 * name, so re-running the script is safe.
 *
 * Needs network access for Cinzel and Instrument Sans (Google Fonts, same
 * source app.blade.php uses) and Playwright's Chromium
 * (`pnpm exec playwright install chromium`). The run fails instead of writing
 * an image when a font did not load, when any text is below 4.5:1 against
 * the pixels behind it, or when text runs into the artwork or the bottom strip.
 */
import { chromium } from '@playwright/test';
import { createHash } from 'node:crypto';
import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const WIDTH = 1200;
const HEIGHT = 630;
const MIN_CONTRAST = 4.5;

// Instagram, WhatsApp and some Discord clients crop a link preview to the
// middle, as narrow as a square. Everything that says what this is stays in
// that square; the strip along the bottom stays in a 5:4 crop; the artwork
// lives in the two bands outside it, where losing it costs nothing.
const SAFE_SQUARE = [(WIDTH - HEIGHT) / 2 + 16, (WIDTH + HEIGHT) / 2 - 16];
const SAFE_FOOTER = [(WIDTH - HEIGHT * 1.25) / 2 + 12, (WIDTH + HEIGHT * 1.25) / 2 - 12];

const STEP = 68;
const TILE = 60;
const BAND_TOP = 26;
const BAND_ROWS = 8;
const BANDS = { left: 32, right: WIDTH - 32 - (STEP + TILE) };

const C = {
    bg: '#1c1919',
    bgAlt: '#211c1c',
    gold: '#d9b45e',
    parchment: '#e6d9b8',
    tile: '#272121',
    tileAlt: '#332b2b',
    tileEdge: '#181414',
    red: '#ef4444',
    redFill: '#582f2f',
    green: '#22c55e',
    greenFill: '#183823',
    goldFill: '#55462c',
    ember: '#e0762f',
};

const TYPES = ['Snakes & Ladders', 'Bingo', 'Skill races', 'Drop races'];

// The strip along the bottom: the two promises first, then what the app plugs into.
const PROMISES = ['Free', 'No ads'];
const FEATURES = ['Discord', 'RuneLite plugin', 'Wise Old Man'];

const VARIANTS = [
    {
        name: 'default',
        subtitle: 'Free events for your clan',
        chips: TYPES,
        art: snakesBoard,
    },
    {
        name: 'beta',
        badge: 'Closed beta',
        subtitle: 'Testers welcome',
        chips: TYPES,
        art: snakesBoard,
    },
    {
        name: 'bingo',
        subtitle: 'Bingo for OSRS clans',
        detail: 'A card of goals, claimed with a screenshot. Line or full house wins.',
        features: ['Discord', 'RuneLite plugin'],
        art: bingoCard,
    },
    {
        name: 'skill-race',
        subtitle: 'Skill races for OSRS clans',
        detail: 'Pick a skill, race on XP gained. Tracked from the hiscores.',
        features: ['Discord', 'Wise Old Man'],
        art: (assets) => raceBoard(assets.skillIcon),
    },
    {
        name: 'drop-race',
        subtitle: 'Drop races for OSRS clans',
        detail: 'Pick a boss, race on kills. Tracked from the hiscores.',
        features: ['Discord', 'Wise Old Man'],
        art: (assets) => raceBoard(assets.bossIcon),
    },
    {
        name: 'battleship',
        subtitle: 'Battleship for OSRS clans',
        detail: 'Hide your fleet, finish tasks, sink theirs.',
        features: ['Discord', 'RuneLite plugin'],
        art: seaBattle,
    },
];

function tileRect(band, row, col, fill, edge, edgeWidth = 1) {
    const x = BANDS[band] + col * STEP;
    const y = BAND_TOP + row * STEP;
    const inset = edgeWidth / 2;
    return `<rect x="${x + inset}" y="${y + inset}" width="${TILE - edgeWidth}" height="${TILE - edgeWidth}" rx="6" fill="${fill}" stroke="${edge}" stroke-width="${edgeWidth}"/>`;
}

const centre = (band, row, col) => [BANDS[band] + col * STEP + TILE / 2, BAND_TOP + row * STEP + TILE / 2];

/** Both bands, two tiles wide; `special(band, row, col)` picks the coloured ones. */
function bands(special, extra = '') {
    let out = '';
    for (const band of Object.keys(BANDS)) {
        for (let row = 0; row < BAND_ROWS; row++) {
            for (let col = 0; col < 2; col++) {
                const s = special(band, row, col);
                out += s
                    ? tileRect(band, row, col, s.fill, s.edge, 2)
                    : tileRect(band, row, col, (row + col) % 2 ? C.tileAlt : C.tile, C.tileEdge);
            }
        }
    }
    return `<svg class="art" viewBox="0 0 ${WIDTH} ${HEIGHT}" width="${WIDTH}" height="${HEIGHT}">${out}${extra}</svg>`;
}

function snakesBoard() {
    const special = (band, row, col) => {
        if (band === 'left' && row === 6 && col === 1) return { fill: C.greenFill, edge: C.green };
        if (band === 'right' && row === 1 && col === 0) return { fill: C.redFill, edge: C.red };
        if (band === 'right' && row === 0 && col === 1) return { fill: C.goldFill, edge: C.gold };
        return null;
    };
    const [lx, ly] = centre('left', 6, 1);
    const [, topY] = centre('left', 2, 1);
    const [rx, ry] = centre('right', 1, 0);
    const [sx, sy] = centre('right', 4, 1);
    return bands(special, `
        <path d="M${lx} ${ly - 34} V${topY}" stroke="#21ab53" stroke-width="3" fill="none" stroke-linecap="round"/>
        <path d="M${lx - 10} ${topY + 12} L${lx} ${topY} L${lx + 10} ${topY + 12}" stroke="#21ab53" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M${rx} ${ry + 34} C${rx} ${ry + 100} ${sx} ${sy - 90} ${sx} ${sy - 4}" stroke="#cf3d3d" stroke-width="3" fill="none" stroke-linecap="round"/>
        <path d="M${sx - 9} ${sy - 14} L${sx} ${sy - 1} L${sx + 9} ${sy - 13}" stroke="#cf3d3d" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
    `);
}

function bingoCard() {
    const lineRow = 3;
    const claimed = new Set(['left,0,1', 'left,1,0', 'left,5,1', 'left,7,0', 'right,0,0', 'right,2,1', 'right,5,0', 'right,6,1']);
    const special = (band, row, col) => {
        if (row === lineRow) return { fill: C.goldFill, edge: C.gold };
        if (claimed.has(`${band},${row},${col}`)) return { fill: C.greenFill, edge: C.green };
        return null;
    };
    const check = ([x, y], color) =>
        `<path d="M${x - 12} ${y} L${x - 3} ${y + 9} L${x + 13} ${y - 9}" stroke="${color}" stroke-width="4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>`;
    let marks = '';
    for (const band of Object.keys(BANDS)) for (let col = 0; col < 2; col++) marks += check(centre(band, lineRow, col), C.gold);
    for (const key of claimed) {
        const [band, row, col] = key.split(',');
        marks += check(centre(band, Number(row), Number(col)), C.green);
    }
    return bands(special, marks);
}

/**
 * What is raced on, large, on the left; four ranked bars standing up on the
 * right. No names — a preview has no room to make them legible, and a
 * made-up name can turn out to be somebody's character.
 */
function raceBoard(icon) {
    const fills = [C.gold, C.ember, C.green, C.red];
    const shares = [1, 0.78, 0.56, 0.38];
    const [ix, iy] = [BANDS.left + (STEP + TILE) / 2, BAND_TOP + 3.5 * STEP + TILE / 2];
    const floor = BAND_TOP + BAND_ROWS * STEP - 8;
    const maxHeight = floor - BAND_TOP;
    const barWidth = (STEP + TILE - 3 * 8) / 4;
    const bars = shares
        .map((share, i) => {
            const h = Math.round(maxHeight * share);
            return `<rect x="${BANDS.right + i * (barWidth + 8)}" y="${floor - h}" width="${barWidth}" height="${h}" rx="6" fill="${fills[i]}" opacity=".85"/>`;
        })
        .join('');
    return `<svg class="art" viewBox="0 0 ${WIDTH} ${HEIGHT}" width="${WIDTH}" height="${HEIGHT}">
        <rect x="${BANDS.left}" y="${BAND_TOP}" width="${STEP + TILE}" height="${maxHeight}" rx="8" fill="${C.tile}" stroke="${C.tileEdge}"/>
        <image href="${icon.src}" x="${ix - icon.width * 2}" y="${iy - icon.height * 2}" width="${icon.width * 4}" height="${icon.height * 4}" style="image-rendering:pixelated"/>
        <rect x="${BANDS.right}" y="${BAND_TOP}" width="${STEP + TILE}" height="${maxHeight}" rx="8" fill="${C.tile}" stroke="${C.tileEdge}"/>
        ${bars}
    </svg>`;
}

/** Two strips of sea with a ship standing in each, one of them under fire. */
function seaBattle() {
    const water = { fill: '#1f5a73', edge: '#0f3546' };
    const unit = TILE / 16;
    const rects = (band, row, col, list) => list
        .map(([color, x, y, w, h]) => `<rect x="${BANDS[band] + col * STEP + x * unit}" y="${BAND_TOP + row * STEP + y * unit}" width="${w * unit}" height="${h * unit}" fill="${color}"/>`)
        .join('');
    const fire = [
        ['#a31d0e', 5, 7, 6, 5], ['#d8371a', 4, 5, 3, 6], ['#d8371a', 9, 4, 3, 7],
        ['#ff7a1f', 6, 3, 4, 8], ['#ffc83d', 7, 6, 3, 5], ['#fff3c4', 8, 8, 1, 3],
    ];
    const splash = [
        ['#8cc3d6', 5, 3, 6, 1], ['#8cc3d6', 3, 4, 2, 2], ['#8cc3d6', 11, 4, 2, 2], ['#8cc3d6', 2, 6, 1, 4], ['#8cc3d6', 13, 6, 1, 4],
        ['#8cc3d6', 3, 10, 2, 2], ['#8cc3d6', 11, 10, 2, 2], ['#8cc3d6', 5, 12, 6, 1], ['#d9f0f7', 7, 7, 2, 2],
    ];
    // Bow up: four tiles tall, narrowing at the top.
    const ship = (flag) => {
        const height = (STEP * 3 + TILE) / unit;
        const hull = [];
        for (let y = 0; y < height; y++) {
            const half = y < 16 ? Math.max(1, Math.round(6 * Math.sqrt(1 - ((16 - y) / 17) ** 2))) : 6;
            hull.push(['#2b1a10', 8 - half, y, half * 2, 1.05]);
            if (half > 1) hull.push(['#6f4322', 9 - half, y, half * 2 - 2, 1.05]);
            if (half > 3) hull.push([y % 5 ? '#96663a' : '#7f532c', 11 - half, y, half * 2 - 6, 1.05]);
        }
        for (const y of [16, 32, 48]) hull.push(['#8d836d', 1, y + 4, 14, 1], ['#efe6cd', 1, y, 14, 4], ['#fffaf0', 2, y + 1, 12, 1], [flag, 7, y + 1, 2, 2]);
        return hull;
    };
    const misses = [['left', 1, 1], ['left', 6, 0], ['right', 0, 0], ['right', 5, 1], ['right', 7, 0]];

    return bands(() => water, [
        rects('left', 2, 0, ship('#c0392b')),
        rects('right', 1, 1, ship('#2d6cc0')),
        rects('right', 2, 1, fire),
        rects('right', 3, 1, fire),
        ...misses.map(([band, row, col]) => rects(band, row, col, splash)),
    ].join(''));
}

async function pngIcon(path) {
    const buffer = await readFile(join(root, path));
    return {
        src: `data:image/png;base64,${buffer.toString('base64')}`,
        width: buffer.readUInt32BE(16),
        height: buffer.readUInt32BE(20),
    };
}

function page(variant, assets) {
    const escape = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
    const chips = variant.chips
        ? `<ul class="chips">${variant.chips.map((c) => `<li><span data-text>${escape(c)}</span></li>`).join('')}</ul>`
        : '';
    const detail = variant.detail ? `<p class="detail" data-text>${escape(variant.detail)}</p>` : '';
    const badge = variant.badge ? `<span class="badge"><span data-text>${escape(variant.badge)}</span></span>` : '';
    const footer = [
        ...PROMISES.map((t) => `<span class="promise" data-text>${escape(t)}</span>`),
        ...(variant.features ?? FEATURES).map((t) => `<span data-text>${escape(t)}</span>`),
    ].join('<span class="dot">•</span>');

    return `<!doctype html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700&family=Instrument+Sans:wght@500;600&display=block">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
html, body { width: ${WIDTH}px; height: ${HEIGHT}px; overflow: hidden; }
body {
    position: relative;
    background:
        radial-gradient(ellipse 90% 90% at 30% 45%, transparent 40%, rgba(0,0,0,.35) 100%),
        conic-gradient(${C.bgAlt} 25%, ${C.bg} 0 50%, ${C.bgAlt} 0 75%, ${C.bg} 0) 0 0 / ${STEP * 2}px ${STEP * 2}px;
    font-family: 'Instrument Sans', sans-serif;
    color: ${C.parchment};
}
.bar { position: absolute; left: 0; right: 0; bottom: 0; height: 10px; background: ${C.gold}; }
.art { position: absolute; left: 0; top: 0; }
.centre {
    position: absolute; left: ${SAFE_SQUARE[0]}px; width: ${SAFE_SQUARE[1] - SAFE_SQUARE[0]}px; top: 0; bottom: 96px;
    display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center;
}
.brand { display: flex; flex-direction: column; align-items: center; gap: 14px; }
.logo { width: 72px; height: 72px; flex: none; shape-rendering: crispEdges; }
.subtitle-row { display: flex; align-items: center; justify-content: center; gap: 16px; margin-top: 20px; }
.badge {
    font-weight: 600; font-size: 32px; line-height: 1;
    padding: 10px 18px; border-radius: 999px;
    background: ${C.gold}; color: ${C.bg};
}
h1 {
    font-family: 'Cinzel', serif; font-weight: 700; font-size: 80px; line-height: 1; white-space: nowrap;
    color: ${C.gold}; letter-spacing: -0.5px;
}
.subtitle { font-weight: 600; font-size: 40px; line-height: 1.15; }
.features {
    position: absolute; left: 0; right: 0; bottom: 40px;
    display: flex; align-items: center; justify-content: center; gap: 10px;
    font-weight: 600; font-size: 28px; line-height: 1; color: ${C.parchment};
}
.features .promise { color: ${C.gold}; }
.features .dot { color: ${C.gold}; opacity: .6; }
.detail { font-weight: 500; font-size: 30px; line-height: 1.3; margin-top: 14px; }
.chips { list-style: none; display: grid; grid-template-columns: max-content max-content; gap: 12px; margin-top: 24px; }
.chips li {
    font-weight: 500; font-size: 28px; line-height: 1;
    padding: 11px 16px; border-radius: 10px;
    background: rgba(0,0,0,.25); border: 2px solid rgba(217,180,94,.45);
}
body.measure [data-text] { visibility: hidden; }
</style></head><body>
<main class="centre">
    <div class="brand">${assets.logo}<h1 data-text>OSRS Events</h1></div>
    <div class="subtitle-row"><p class="subtitle" data-text>${escape(variant.subtitle)}</p>${badge}</div>
    ${detail}${chips}
</main>
<footer class="features">${footer}</footer>
${variant.art(assets)}
<div class="bar"></div>
</body></html>`;
}

async function assertFonts(tab) {
    const missing = await tab.evaluate(async () => {
        const wanted = ['700 80px Cinzel', '600 40px "Instrument Sans"', '500 28px "Instrument Sans"'];
        const out = [];
        for (const font of wanted) {
            const faces = await document.fonts.load(font);
            if (!faces.length) out.push(font);
        }
        await document.fonts.ready;
        return out;
    });
    if (missing.length) throw new Error(`fonts did not load: ${missing.join(', ')}`);
}

/**
 * Worst-case WCAG contrast for every [data-text] node: its colour against
 * the lightest and darkest pixel behind it, read from a second render with
 * the text hidden. Measured, so a gradient or a border that ends up under a
 * glyph counts.
 */
async function measure(tab, backgroundPng) {
    return tab.evaluate(async (bgSrc) => {
        const img = new Image();
        img.src = bgSrc;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0);

        const lum = ([r, g, b]) => {
            const f = (v) => ((v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
            return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
        };
        const ratio = (a, b) => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);

        return [...document.querySelectorAll('[data-text]')].map((el) => {
            const range = document.createRange();
            range.selectNodeContents(el);
            const rects = [...range.getClientRects()];
            const fg = lum(getComputedStyle(el).color.match(/\d+/g).slice(0, 3).map(Number));
            let lo = 1;
            let hi = 0;
            for (const r of rects) {
                const x = Math.max(0, Math.floor(r.left));
                const y = Math.max(0, Math.floor(r.top));
                const w = Math.min(canvas.width - x, Math.ceil(r.width));
                const h = Math.min(canvas.height - y, Math.ceil(r.height));
                const px = ctx.getImageData(x, y, w, h).data;
                for (let i = 0; i < px.length; i += 4) {
                    const l = lum([px[i], px[i + 1], px[i + 2]]);
                    lo = Math.min(lo, l);
                    hi = Math.max(hi, l);
                }
            }
            const box = el.getBoundingClientRect();
            return {
                text: el.textContent.trim(),
                inFooter: !!el.closest('.features'),
                left: Math.min(...rects.map((r) => r.left)),
                right: Math.max(...rects.map((r) => r.right)),
                fontSize: parseFloat(getComputedStyle(el).fontSize),
                contrast: Math.min(ratio(fg, lo), ratio(fg, hi)),
                bottom: box.bottom,
            };
        });
    }, backgroundPng);
}

const previewIndex = process.argv.indexOf('--preview');
const previewDir = previewIndex > -1 ? process.argv[previewIndex + 1] : null;

const logoSvg = (await readFile(join(root, 'resources/images/logo/osrs-events-logo-color.svg'), 'utf8'))
    .replace(/<svg[^>]*>/, '<svg class="logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16">');
const assets = {
    logo: logoSvg,
    skillIcon: await pngIcon('public/images/osrs/skills/woodcutting.png'),
    bossIcon: await pngIcon('public/images/osrs/bosses/vorkath.png'),
};

const OUT_DIR = 'public/images/og';
const MANIFEST = 'resources/js/og-images.json';
// Variants that fail a check keep their previous entry.
const manifest = JSON.parse(await readFile(join(root, MANIFEST), 'utf8').catch(() => '{}'));
await mkdir(join(root, OUT_DIR), { recursive: true });
const existing = await readdir(join(root, OUT_DIR));

const browser = await chromium.launch();
const tab = await browser.newPage({ viewport: { width: WIDTH, height: HEIGHT }, deviceScaleFactor: 1 });
let failed = false;

try {
    for (const variant of VARIANTS) {
        await tab.setContent(page(variant, assets), { waitUntil: 'networkidle' });
        await assertFonts(tab);

        const image = await tab.screenshot({ type: 'png' });
        await tab.evaluate(() => document.body.classList.add('measure'));
        const background = await tab.screenshot({ type: 'png' });
        const footerTop = await tab.evaluate(() => document.querySelector('.features').getBoundingClientRect().top);
        const results = await measure(tab, `data:image/png;base64,${background.toString('base64')}`);

        const problems = [];
        for (const r of results) {
            if (r.contrast < MIN_CONTRAST) problems.push(`"${r.text}" contrast ${r.contrast.toFixed(2)}:1`);
            if (r.fontSize < 28) problems.push(`"${r.text}" is ${r.fontSize}px, under 28px`);
            const [from, to] = r.inFooter ? SAFE_FOOTER : SAFE_SQUARE;
            if (r.left < from || r.right > to) problems.push(`"${r.text}" leaves the area a cropped preview keeps (${Math.round(r.left)}–${Math.round(r.right)}px, allowed ${Math.round(from)}–${Math.round(to)}px)`);
            if (!r.inFooter && r.bottom > footerTop - 20) problems.push(`"${r.text}" runs into the bottom strip`);
            if (r.bottom > HEIGHT - 30) problems.push(`"${r.text}" runs off the bottom`);
        }

        const worst = Math.min(...results.map((r) => r.contrast));
        console.log(`${variant.name}  worst contrast ${worst.toFixed(2)}:1  smallest text ${Math.min(...results.map((r) => r.fontSize))}px`);
        for (const r of results) console.log(`    ${r.contrast.toFixed(2)}:1  ${r.fontSize}px  ${r.text}`);

        if (problems.length) {
            failed = true;
            console.error(`  not written:\n    ${problems.join('\n    ')}`);
            continue;
        }

        const hash = createHash('sha256').update(image).digest('hex').slice(0, 8);
        const file = `${variant.name}-${hash}.png`;
        for (const old of existing.filter((f) => f !== file && f.startsWith(`${variant.name}-`) && /^[0-9a-f]{8}\.png$/.test(f.slice(variant.name.length + 1)))) {
            await rm(join(root, OUT_DIR, old));
        }
        await writeFile(join(root, OUT_DIR, file), image);
        manifest[variant.name] = `/${OUT_DIR.replace(/^public\//, '')}/${file}`;

        if (previewDir) {
            const small = await browser.newPage({ viewport: { width: 400, height: 210 } });
            await small.setContent(
                `<body style="margin:0"><img style="display:block;width:400px;height:210px" src="data:image/png;base64,${image.toString('base64')}"></body>`,
            );
            await mkdir(previewDir, { recursive: true });
            await small.screenshot({ path: join(previewDir, `${variant.name}-400.png`) });
            await small.close();
        }
    }
} finally {
    await browser.close();
}

await writeFile(join(root, MANIFEST), `${JSON.stringify(manifest, null, 4)}\n`);

if (failed) process.exit(1);
