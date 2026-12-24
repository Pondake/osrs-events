import { trans, transChoice } from 'laravel-vue-i18n';
import { ordinal } from '@/Support/board';
import { formatShort, toMoment } from '@/Support/eventTime';

const W = 1200;
const H = 630;
const GAME = '"RuneScape Bold 12"';
const SERIF = '"Cinzel Variable", Georgia, serif';
const SANS = '"Instrument Sans", system-ui, sans-serif';

// Same rects as AppLogo.vue, on its 16-unit grid.
const LOGO = [
    [1, 9, 1, 4, '#c15c1f'], [2, 9, 1, 1, '#c15c1f'], [2, 12, 1, 1, '#c15c1f'],
    [3, 7, 5, 8, '#e0762f'], [3, 7, 1, 8, '#f09a4e'], [3, 14, 5, 1, '#b4501a'], [3, 4, 5, 2, '#ffcf5c'],
    [15, 9, 1, 4, '#9a721e'], [14, 9, 1, 1, '#9a721e'], [14, 12, 1, 1, '#9a721e'],
    [9, 7, 5, 8, '#d4a33e'], [9, 7, 1, 8, '#eec257'], [9, 14, 5, 1, '#9a721e'], [9, 4, 5, 2, '#f2d894'],
    [7, 1, 2, 2, '#ffcf5c'], [4, 2, 1, 1, '#e0762f'], [11, 2, 1, 1, '#d4a33e'],
];

const RING = { 1: '#fbbf24', 2: '#d4d4d8', 3: '#b45309' };

function loadImage(url) {
    if (!url) return Promise.resolve(null);

    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

function fit(ctx, text, max) {
    if (ctx.measureText(text).width <= max) return text;

    let cut = text;
    while (cut.length > 1 && ctx.measureText(`${cut}…`).width > max) cut = cut.slice(0, -1);

    return `${cut}…`;
}

// One line, shrinking from 64px to 50px; past that two balanced lines at 44px.
function nameLines(ctx, text, max) {
    for (let size = 64; size >= 50; size -= 2) {
        ctx.font = `900 ${size}px ${SERIF}`;
        if (ctx.measureText(text).width <= max) return { size, lines: [text] };
    }

    ctx.font = `900 44px ${SERIF}`;
    const words = text.split(' ');
    let best = null;
    for (let i = 1; i < words.length; i++) {
        const lines = [words.slice(0, i).join(' '), words.slice(i).join(' ')];
        const widest = Math.max(...lines.map((line) => ctx.measureText(line).width));
        if (!best || widest < best.widest) best = { lines, widest };
    }
    if (!best) return { size: 50, lines: [fit(ctx, text, max)] };

    return { size: 44, lines: best.lines.map((line) => fit(ctx, line, max)) };
}

function initials(label) {
    return label.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0].toUpperCase()).join('');
}

function avatar(ctx, img, label, x, y, size, ring) {
    ctx.save();
    ctx.beginPath();
    ctx.arc(x + size / 2, y + size / 2, size / 2, 0, Math.PI * 2);
    ctx.closePath();
    ctx.fillStyle = '#2e2926';
    ctx.fill();
    ctx.clip();
    if (img) {
        ctx.drawImage(img, x, y, size, size);
    } else {
        ctx.fillStyle = '#d6d3d1';
        ctx.font = `600 ${Math.round(size * 0.38)}px ${SANS}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(initials(label), x + size / 2, y + size / 2 + 2);
    }
    ctx.restore();

    ctx.beginPath();
    ctx.arc(x + size / 2, y + size / 2, size / 2 + 3, 0, Math.PI * 2);
    ctx.lineWidth = size > 100 ? 8 : 5;
    ctx.strokeStyle = ring;
    ctx.stroke();
}

// Same layers as the card: dark outer line, stone bevel, dark inner line, striped panel.
function frame(ctx, x, y, w, h) {
    ctx.fillStyle = '#0c0a09';
    ctx.fillRect(x - 9, y - 9, w + 18, h + 18);
    ctx.fillStyle = '#57534e';
    ctx.fillRect(x - 6, y - 6, w + 12, h + 12);
    ctx.fillStyle = '#292524';
    ctx.fillRect(x - 3, y - 3, w + 6, h + 6);
    ctx.fillStyle = '#0c0a09';
    ctx.fillRect(x, y, w, h);
    ctx.fillStyle = '#1f1b18';
    ctx.fillRect(x + 3, y + 3, w - 6, h - 6);

    ctx.save();
    ctx.beginPath();
    ctx.rect(x + 3, y + 3, w - 6, h - 6);
    ctx.clip();
    ctx.strokeStyle = 'rgba(255,255,255,0.03)';
    ctx.lineWidth = 6;
    for (let i = -h; i < w; i += 17) {
        ctx.beginPath();
        ctx.moveTo(x + i, y + h);
        ctx.lineTo(x + i + h, y);
        ctx.stroke();
    }
    ctx.restore();
}

function slot(ctx, x, y, size) {
    ctx.fillStyle = '#0c0a09';
    ctx.fillRect(x, y, size, size);
    ctx.fillStyle = '#78716c99';
    ctx.fillRect(x + 3, y + 3, size - 6, size - 6);
    ctx.fillStyle = '#0f0d0c';
    ctx.fillRect(x + 6, y + 6, size - 12, size - 12);
}

function sparkle(ctx, cx, cy, r) {
    ctx.beginPath();
    ctx.moveTo(cx, cy - r);
    ctx.quadraticCurveTo(cx, cy, cx + r, cy);
    ctx.quadraticCurveTo(cx, cy, cx, cy + r);
    ctx.quadraticCurveTo(cx, cy, cx - r, cy);
    ctx.quadraticCurveTo(cx, cy, cx, cy - r);
    ctx.fillStyle = '#fbbf24';
    ctx.shadowColor = '#fcd34d';
    ctx.shadowBlur = 10;
    ctx.fill();
    ctx.shadowBlur = 0;
}

function shadowText(ctx, text, x, y, colour, offset = 3) {
    ctx.fillStyle = '#000';
    ctx.fillText(text, x + offset, y + offset);
    ctx.fillStyle = colour;
    ctx.fillText(text, x, y);
}

async function draw(canvas, { eventTitle, places, finishedAt, team, mvp }, withPictures) {
    const ctx = canvas.getContext('2d');
    const pictures = withPictures ? await Promise.all(places.slice(0, 3).map((place) => loadImage(place.avatarUrl))) : [];

    const glow = ctx.createRadialGradient(W / 2, 250, 40, W / 2, 250, 700);
    glow.addColorStop(0, '#4a3511');
    glow.addColorStop(1, '#1c1917');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, W, H);

    // Header: the mark and the wordmark, as in the site header.
    LOGO.forEach(([x, y, w, h, colour]) => {
        ctx.fillStyle = colour;
        ctx.fillRect(56 + x * 4, 40 + y * 4, w * 4, h * 4);
    });
    ctx.imageSmoothingEnabled = false;
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'left';
    ctx.font = `36px ${GAME}`;
    shadowText(ctx, 'OSRS Events', 136, 88, '#ffffff');
    const headerMiddle = 88 - ctx.measureText('OSRS Events').actualBoundingBoxAscent / 2;

    // The title shrinks before it is cut, and sits on the wordmark's optical middle.
    ctx.textAlign = 'right';
    let titleSize = 26;
    ctx.font = `600 ${titleSize}px ${SERIF}`;
    while (titleSize > 20 && ctx.measureText(eventTitle).width > 720) ctx.font = `600 ${--titleSize}px ${SERIF}`;
    const title = fit(ctx, eventTitle, 720);
    const titleBox = ctx.measureText(title);
    ctx.fillStyle = '#d6d3d1';
    ctx.fillText(title, W - 56, headerMiddle + (titleBox.actualBoundingBoxAscent - titleBox.actualBoundingBoxDescent) / 2);

    // The panel.
    const px = 64;
    const py = 150;
    const pw = W - 128;
    const ph = 360;
    frame(ctx, px, py, pw, ph);

    const winner = places[0];
    const tx = px + 300;
    const tw = pw - 300 - 40;
    const name = nameLines(ctx, winner.label, tw);
    const twoLines = name.lines.length > 1;
    [[px + 520, py + (twoLines ? 34 : 50), 9], [px + 820, py + (twoLines ? 54 : 70), 12], [px + 980, py + 250, 8], [px + 690, py + 300, 7]].forEach(([x, y, r]) => sparkle(ctx, x, y, r));

    slot(ctx, px + 40, py + 70, 220);
    avatar(ctx, pictures[0], winner.label, px + 66, py + 96, 168, RING[1]);

    ctx.textAlign = 'left';
    ctx.font = `48px ${GAME}`;
    shadowText(ctx, trans('events.winner_congrats'), tx, py + (twoLines ? 88 : 100), '#fbbf24');

    ctx.font = `900 ${name.size}px ${SERIF}`;
    name.lines.forEach((line, index) => {
        shadowText(ctx, line, tx, py + (twoLines ? 144 + index * 48 : 178), '#ffffff', 3);
    });

    ctx.font = `500 26px ${SANS}`;
    ctx.fillStyle = '#d6d3d1';
    const when = toMoment(finishedAt);
    const parts = [trans(team ? 'events.winner_eyebrow_team' : 'events.winner_eyebrow')];
    if (when) parts.push(formatShort(when));
    ctx.fillText(fit(ctx, parts.join('  ·  '), tw), tx, py + (twoLines ? 232 : 224));

    const runners = places.slice(1, 3);
    let rx = tx;
    runners.forEach((place, index) => {
        if (index > 0) {
            ctx.fillStyle = '#57534e99';
            ctx.fillRect(rx - 26, py + 278, 2, 52);
        }
        ctx.font = `36px ${GAME}`;
        shadowText(ctx, ordinal(place.rank), rx, py + 318, '#fbbf24', 2);
        const avatarX = rx + 66;
        avatar(ctx, pictures[index + 1], place.label, avatarX, py + 280, 48, RING[place.rank]);
        ctx.font = `600 26px ${SANS}`;
        ctx.fillStyle = '#ffffff';
        const name = fit(ctx, place.label, 250);
        ctx.fillText(name, avatarX + 62, py + 313);
        rx = avatarX + 62 + ctx.measureText(name).width + 52;
    });

    // Footer.
    ctx.font = `28px ${GAME}`;
    ctx.textAlign = 'left';
    shadowText(ctx, 'osrs-events.com', 56, H - 52, '#fbbf24', 2);
    ctx.textAlign = 'right';
    ctx.font = `500 24px ${SANS}`;
    ctx.fillStyle = '#a8a29e';
    ctx.fillText(fit(ctx, mvp ? trans('events.summary_image_mvp', { name: mvp.name, tiles: transChoice('events.summary_tiles', mvp.tiles, { count: mvp.tiles }) }) : trans('home.title'), 720), W - 56, H - 54);
}

function toBlob(canvas) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('Empty canvas'))), 'image/png');
    });
}

/**
 * A 1200×630 PNG of the result, branded for sharing. Avatars come from
 * Discord's CDN; if one of them refuses CORS the canvas is tainted, so the
 * image is drawn again with initials instead of failing.
 */
export async function renderWinnerImage(data) {
    await Promise.all([
        document.fonts.load(`48px ${GAME}`),
        document.fonts.load(`900 64px ${SERIF}`),
        document.fonts.load(`500 28px ${SANS}`),
    ]).catch((error) => console.error(error));

    for (const withPictures of [true, false]) {
        const canvas = document.createElement('canvas');
        canvas.width = W;
        canvas.height = H;
        await draw(canvas, data, withPictures);

        try {
            return await toBlob(canvas);
        } catch (error) {
            if (!withPictures) throw error;
            console.error(error);
        }
    }

    throw new Error('Could not draw the result image');
}
